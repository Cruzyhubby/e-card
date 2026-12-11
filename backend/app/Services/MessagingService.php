<?php

namespace App\Services;

use App\Mail\InvitationMail;
use App\Models\Event;
use App\Models\Guest;
use App\Models\MessageDispatch;
use App\Services\WhatsApp\WhatsAppApiException;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class MessagingService
{
    public function __construct(
        private readonly EcardRendererService $ecards,
        private readonly PlatformSettings $settings,
    ) {}

    /**
     * Dispatch invitations for an event.
     *
     * @param  list<int>|null  $guestIds
     * @return array{sent: int, skipped: int, failed: int, errors: list<string>, event: Event}
     */
    public function dispatchToEvent(Event $event, string $channel, ?array $guestIds = null, ?string $template = null): array
    {
        $query = $event->guests();

        if ($guestIds !== null) {
            $query->whereIn('id', $guestIds);
        } else {
            $query->where('status', 'pending');
        }

        // SMTP delivery is synchronous; give large lists room beyond PHP's
        // default 30-second execution limit.
        @set_time_limit(0);

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $errors = [];

        foreach ($query->orderBy('name')->get() as $guest) {
            if ($guest->status === 'cancelled' || $this->recipient($guest, $channel) === null) {
                $skipped++;

                continue;
            }

            $result = $this->sendToGuest($event, $guest, $channel, $template);

            if ($result['sent']) {
                $sent++;

                continue;
            }

            $failed++;

            if ($result['error'] !== null && ! in_array($result['error'], $errors, true)) {
                $errors[] = $result['error'];
            }
        }

        if ($sent > 0 && $event->invitation_status !== 'live') {
            $event->update(['invitation_status' => 'live']);
        }

        return [
            'sent' => $sent,
            'skipped' => $skipped,
            'failed' => $failed,
            'errors' => array_slice($errors, 0, 3),
            'event' => $event->refresh()->loadGuestStats(),
        ];
    }

    /**
     * @return array{sent: bool, message: string, error: string|null}
     */
    public function sendToGuest(Event $event, Guest $guest, string $channel, ?string $template = null): array
    {
        $message = $this->compose($event, $guest, $channel, $template);
        $recipient = $this->recipient($guest, $channel) ?? '';

        $dispatch = MessageDispatch::create([
            'event_id' => $event->id,
            'guest_id' => $guest->id,
            'channel' => $channel,
            'recipient' => $recipient,
            'status' => 'queued',
        ]);

        try {
            $providerMessageId = $this->deliver($event, $guest, $recipient, $channel, $message);
        } catch (Throwable $exception) {
            $dispatch->update([
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);

            Log::error('Invitation dispatch failed.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'channel' => $channel,
                'error' => $exception->getMessage(),
            ]);

            return ['sent' => false, 'message' => $message, 'error' => $exception->getMessage()];
        }

        $dispatch->update([
            'status' => 'sent',
            'provider_message_id' => $providerMessageId,
            'sent_at' => now(),
        ]);

        if (! in_array($guest->status, ['checked_in', 'cancelled'], true)) {
            $guest->update(['status' => 'sent']);
        }

        if ($event->invitation_status !== 'live') {
            $event->update(['invitation_status' => 'live']);
        }

        return ['sent' => true, 'message' => $message, 'error' => null];
    }

    public function compose(Event $event, Guest $guest, string $channel, ?string $template = null): string
    {
        $template = $template ?: (string) config("eclat.message_templates.{$channel}", '');

        $tableNumber = $guest->table_number !== null
            ? (string) $guest->table_number
            : (string) config('eclat.unassigned_table_label');

        return strtr($template, [
            '{guest_name}' => $guest->name,
            '{table_number}' => $tableNumber,
            '{event_title}' => $event->title,
            '{ticket_number}' => $guest->ticket_number,
            '{qr_link}' => rtrim((string) config('app.url'), '/').'/i/'.$guest->qr_token,
        ]);
    }

    private function deliver(Event $event, Guest $guest, string $recipient, string $channel, string $message): ?string
    {
        if ($channel === 'email') {
            return $this->deliverEmail($event, $guest, $recipient, $message);
        }

        if ($channel === 'sms') {
            return $this->deliverSms($event, $guest, $recipient, $message);
        }

        return $this->deliverWhatsApp($event, $guest, $recipient, $message);
    }

    private function deliverSms(Event $event, Guest $guest, string $recipient, string $message): ?string
    {
        $provider = trim((string) $this->platformValue('sms.provider', (string) config('services.sms.provider', 'kilakona')));
        $driver = $this->driver();

        if ($driver !== 'live' || $provider === 'log' || $provider === '') {
            Log::info('SMS invitation dispatched through the log driver.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'to' => $recipient,
                'message' => $message,
            ]);

            return null;
        }

        return $this->deliverKilakonaSms($event, $guest, $recipient, $message);
    }

    private function deliverKilakonaSms(Event $event, Guest $guest, string $recipient, string $message): ?string
    {
        $apiKey = trim((string) $this->platformValue('sms.api_key', (string) config('services.sms.api_key', '')));
        $apiSecret = trim((string) $this->platformValue('sms.api_secret', (string) config('services.sms.api_secret', '')));

        if ($apiKey === '' || $apiSecret === '') {
            throw new RuntimeException('Kilakona API key and secret are not configured.');
        }

        $countryCode = trim((string) $this->settings->get('sms.country_code', (string) config('services.sms.country_code', '255')));
        $phone = PhoneNumber::normalize($recipient, $countryCode !== '' ? $countryCode : '255');

        if ($phone === null) {
            throw new RuntimeException('Guest phone number cannot be used for SMS.');
        }

        $baseUrl = rtrim((string) $this->platformValue('sms.base_url', (string) config('services.sms.base_url', 'https://messaging.kilakona.co.tz')), '/');
        $path = '/'.ltrim((string) $this->platformValue('sms.send_path', (string) config('services.sms.send_path', '/api/v1/vendor/message/send')), '/');
        $senderId = trim((string) $this->platformValue('sms.sender_id', (string) config('services.sms.sender_id', '')));

        if ($senderId === '') {
            throw new RuntimeException('Kilakona sender ID is not configured.');
        }

        $response = Http::withHeaders([
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
        ])
            ->acceptJson()
            ->timeout(20)
            ->post($baseUrl.$path, [
                'senderId' => $senderId,
                'messageType' => 'text',
                'message' => $message,
                'contacts' => $phone,
            ]);

        $payload = $response->json();

        if ($response->failed() || ! is_array($payload) || ($payload['success'] ?? false) !== true) {
            throw new RuntimeException('Kilakona SMS API error: '.$response->body());
        }

        $validContacts = $payload['data']['validContacts'] ?? null;

        if (is_numeric($validContacts) && (int) $validContacts < 1) {
            throw new RuntimeException('Kilakona rejected the recipient phone number.');
        }

        $providerMessageId = $payload['data']['shootId']
            ?? $payload['data']['id']
            ?? $payload['message_id']
            ?? $payload['id'];

        return is_scalar($providerMessageId) ? (string) $providerMessageId : null;
    }

    private function deliverWhatsApp(Event $event, Guest $guest, string $recipient, string $message): ?string
    {
        $driver = $this->driver();

        if ($driver !== 'live') {
            Log::info('WhatsApp invitation dispatched through the log driver.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'to' => $recipient,
                'message' => $message,
            ]);

            return null;
        }

        $token = $this->platformValue('whatsapp.token', (string) config('services.whatsapp.token'));
        $phoneNumberId = $this->platformValue('whatsapp.phone_number_id', (string) config('services.whatsapp.phone_number_id'));

        if ($token === '' || $phoneNumberId === '') {
            Log::info('WhatsApp invitation dispatched through the log driver.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'to' => $recipient,
                'message' => $message,
            ]);

            return null;
        }

        $countryCode = trim((string) $this->settings->get('sms.country_code', (string) config('services.sms.country_code', '255')));
        $phone = PhoneNumber::normalize($recipient, $countryCode !== '' ? $countryCode : '255');

        if ($phone === null) {
            throw new RuntimeException('Guest phone number cannot be used for WhatsApp.');
        }

        $version = $this->platformValue('whatsapp.api_version', (string) config('services.whatsapp.api_version', 'v21.0'));
        $client = new WhatsAppClient($token, $phoneNumberId, $version);

        try {
            $templateName = trim((string) $this->settings->get('whatsapp.template_name', ''));

            if ($templateName !== '') {
                return $this->deliverWhatsAppTemplate($client, $event, $guest, $phone, $templateName);
            }

            // Free-form fallback: card PNG first, then the text message. This
            // only works for test numbers or inside the 24-hour reply window.
            $mediaId = $client->uploadMedia($this->ecards->cardPng($guest, $event));
            $client->sendImage($phone, $mediaId);

            return $client->sendText($phone, $message);
        } catch (WhatsAppApiException $exception) {
            throw new RuntimeException($exception->friendlyMessage(), 0, $exception);
        }
    }

    private function deliverWhatsAppTemplate(
        WhatsAppClient $client,
        Event $event,
        Guest $guest,
        string $phone,
        string $templateName,
    ): ?string {
        $language = trim((string) $this->settings->get('whatsapp.template_language', 'en_US'));
        $headerImage = (string) $this->settings->get('whatsapp.template_header_image', 'yes') !== 'no';

        $mediaId = $headerImage
            ? $client->uploadMedia($this->ecards->cardPng($guest, $event))
            : null;

        $tableNumber = $guest->table_number !== null
            ? (string) $guest->table_number
            : (string) config('eclat.unassigned_table_label');

        $ticketNumber = trim((string) $guest->ticket_number);

        return $client->sendTemplate(
            $phone,
            $templateName,
            $language !== '' ? $language : 'en_US',
            [
                $guest->name,
                $event->title,
                $tableNumber,
                $ticketNumber !== '' ? $ticketNumber : 'N/A',
                rtrim((string) config('app.url'), '/').'/i/'.$guest->qr_token,
            ],
            $mediaId
        );
    }

    private function deliverEmail(Event $event, Guest $guest, string $recipient, string $message): ?string
    {
        $driver = $this->driver();

        if ($driver !== 'live') {
            Log::info('Email invitation dispatched through the log driver.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'to' => $recipient,
                'message' => $message,
            ]);

            return null;
        }

        // Hosts such as Render's free tier block outbound SMTP, so the
        // Apps Script relay (plain HTTPS) takes priority when configured.
        $relayUrl = $this->platformValue('mail.relay_url', '');

        if ($relayUrl !== '') {
            return $this->deliverGmailRelay($event, $guest, $recipient, $message, $relayUrl);
        }

        $host = $this->platformValue('mail.host', '');

        if ($host === '' && config('mail.default') === 'log') {
            Log::info('Email invitation dispatched through the log driver.', [
                'event_id' => $event->id,
                'guest_id' => $guest->id,
                'to' => $recipient,
                'message' => $message,
            ]);

            return null;
        }

        if ($host !== '') {
            // Hosts such as Render free cannot open the standard SMTP ports
            // (25/465/587). Fail fast for those, but still allow providers
            // that publish an alternate port such as 2525.
            $port = (int) $this->settings->get('mail.port', 587);

            if (config('eclat.smtp_blocked') && in_array($port, [25, 465, 587], true)) {
                throw new RuntimeException('This host blocks outbound SMTP ports 25, 465 and 587, so email cannot be sent directly. Use an SMTP provider on port 2525, or add the Gmail relay URL and secret in Platform settings → Gmail relay.');
            }

            $this->applySmtpSettings($host);
        }

        $png = null;
        $svg = null;

        try {
            // Email clients (Gmail included) drop inline SVG, so send the
            // same PNG card the WhatsApp channel uses.
            $png = $this->ecards->cardPng($guest, $event);
        } catch (Throwable $exception) {
            Log::warning('E-card PNG unavailable for the email invitation; falling back to SVG.', [
                'guest_id' => $guest->id,
                'event_id' => $event->id,
                'error' => $exception->getMessage(),
            ]);
            $svg = $this->ecards->render($guest, $event);
        }

        Mail::to($recipient)->send(new InvitationMail(
            $event,
            $guest,
            $message,
            $png,
            $svg,
        ));

        return null;
    }

    /**
     * Deliver through the Google Apps Script relay (HTTPS), used when the
     * hosting provider blocks outbound SMTP ports.
     */
    private function deliverGmailRelay(Event $event, Guest $guest, string $recipient, string $message, string $relayUrl): ?string
    {
        $secret = (string) $this->settings->get('mail.relay_secret', '');

        if (trim($secret) === '') {
            throw new RuntimeException('Gmail relay secret is not configured.');
        }

        $cid = 'fahari-card';

        try {
            $png = $this->ecards->cardPng($guest, $event, 720);
        } catch (Throwable $exception) {
            throw new RuntimeException('E-card PNG conversion failed for the email relay.', 0, $exception);
        }

        // The mailable renders with a cid: image placeholder; the script
        // attaches the PNG as an inline image under that same cid.
        $html = (new InvitationMail($event, $guest, $message, null, null, $cid))->render();

        $response = Http::acceptJson()
            ->timeout(45)
            ->post($relayUrl, [
                'secret' => $secret,
                'to' => $recipient,
                'subject' => 'You are invited to '.$event->title,
                'name' => $this->platformValue('mail.from_name', 'Fahari Creative'),
                'html' => $html,
                'text' => $message."\n\nOpen your invitation: ".$guest->invitation_url,
                'cid' => $cid,
                'card' => base64_encode($png),
            ]);

        $payload = $response->json();

        if ($response->failed() || ! is_array($payload) || ($payload['ok'] ?? false) !== true) {
            $detail = is_array($payload) && isset($payload['error']) && is_scalar($payload['error'])
                ? (string) $payload['error']
                : mb_substr((string) $response->body(), 0, 300);

            throw new RuntimeException('Gmail relay error: '.$detail);
        }

        return null;
    }

    private function driver(): string
    {
        return $this->settings->has('messaging.driver')
            ? (string) $this->settings->get('messaging.driver')
            : (string) config('eclat.messaging_driver', 'log');
    }

    private function platformValue(string $key, string $environment): string
    {
        $value = $this->settings->has($key) ? (string) $this->settings->get($key) : $environment;

        return trim($value);
    }

    private function applySmtpSettings(string $host): void
    {
        $encryption = (string) $this->settings->get('mail.encryption', 'tls');

        // Tolerate hosts pasted as URLs, e.g. "https://smtp.gmail.com/".
        $host = rtrim((string) preg_replace('#^[a-z][a-z0-9+.-]*://#i', '', trim($host)), '/');

        // Fail fast when an SMTP port is unreachable instead of hanging
        // a minute per guest (e.g. blocked ports on free hosting).
        @ini_set('default_socket_timeout', '15');

        Config::set('mail.default', 'smtp');
        Config::set('mail.mailers.smtp.host', $host);
        Config::set('mail.mailers.smtp.port', (int) $this->settings->get('mail.port', 587));
        Config::set('mail.mailers.smtp.username', (string) $this->settings->get('mail.username', ''));
        Config::set('mail.mailers.smtp.password', (string) $this->settings->get('mail.password', ''));
        Config::set('mail.mailers.smtp.encryption', $encryption === 'none' ? null : $encryption);
        Config::set('mail.mailers.smtp.timeout', 15);

        $fromAddress = (string) $this->settings->get('mail.from_address', '');

        if ($fromAddress !== '') {
            Config::set('mail.from.address', $fromAddress);
        }

        $fromName = (string) $this->settings->get('mail.from_name', '');

        if ($fromName !== '') {
            Config::set('mail.from.name', $fromName);
        }

        Mail::purge('smtp');
    }

    private function recipient(Guest $guest, string $channel): ?string
    {
        $value = trim((string) ($channel === 'email' ? $guest->email : $guest->phone));

        return $value === '' ? null : $value;
    }
}
