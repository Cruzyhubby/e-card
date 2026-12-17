<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiWhatsAppMessage;
use App\Models\WhatsAppWebhookEvent;
use App\Services\PlatformSettings;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class WhatsAppWebhookController extends Controller
{
    /**
     * Meta webhook verification handshake.
     */
    public function verify(Request $request, PlatformSettings $settings): Response
    {
        $mode = (string) ($request->query('hub_mode') ?? $request->query('hub.mode') ?? '');
        $token = (string) ($request->query('hub_verify_token') ?? $request->query('hub.verify_token') ?? '');
        $challenge = (string) ($request->query('hub_challenge') ?? $request->query('hub.challenge') ?? '');

        $expected = trim((string) $settings->get('whatsapp.webhook_verify_token', ''));

        if ($mode !== 'subscribe' || $token === '') {
            return response('Forbidden', 403);
        }

        if ($expected === '') {
            // First handshake enrolls the token; later handshakes must match it.
            if (! preg_match('/^[A-Za-z0-9._:-]{16,128}$/', $token)) {
                return response('Forbidden', 403);
            }

            $settings->update(['whatsapp.webhook_verify_token' => $token]);
            $expected = $token;
        }

        if (! hash_equals($expected, $token)) {
            return response('Forbidden', 403);
        }

        return response($challenge, 200)->header('Content-Type', 'text/plain');
    }

    /**
     * Store delivery status and inbound message events for diagnostics.
     */
    public function receive(Request $request, PlatformSettings $settings): Response
    {
        if (! $this->authorized($request, $settings)) {
            return response('Forbidden', 403);
        }

        $payload = json_decode($request->getContent(), true);

        if (! is_array($payload)) {
            return response('EVENT_RECEIVED', 200);
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            foreach ((array) ($entry['changes'] ?? []) as $change) {
                if (! is_array($change) || ! is_array($change['value'] ?? null)) {
                    continue;
                }

                $this->recordStatuses($change['value']);
                $this->recordInboundMessages($change['value']);
            }
        }

        return response('EVENT_RECEIVED', 200);
    }

    private function authorized(Request $request, PlatformSettings $settings): bool
    {
        $appSecret = trim((string) $settings->get('whatsapp.app_secret', ''));

        if ($appSecret !== '') {
            $header = (string) $request->header('X-Hub-Signature-256', '');
            $expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $appSecret);

            return $header !== '' && hash_equals($expected, $header);
        }

        $expected = trim((string) $settings->get('whatsapp.webhook_verify_token', ''));

        if ($expected === '') {
            return false;
        }

        $provided = (string) ($request->query('token') ?: $request->route('token') ?: '');

        return $provided !== '' && hash_equals($expected, $provided);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function recordStatuses(array $value): void
    {
        foreach ((array) ($value['statuses'] ?? []) as $status) {
            if (! is_array($status)) {
                continue;
            }

            $wamid = is_string($status['id'] ?? null) && $status['id'] !== '' ? $status['id'] : null;
            $state = is_string($status['status'] ?? null) ? $status['status'] : 'unknown';
            $recipient = isset($status['recipient_id']) ? (string) $status['recipient_id'] : '';
            $error = is_array($status['errors'][0] ?? null) ? $status['errors'][0] : [];

            $errorCode = isset($error['code']) && is_numeric($error['code']) ? (int) $error['code'] : null;
            $errorTitle = is_string($error['title'] ?? null) ? $error['title'] : null;
            $errorMessage = is_string($error['message'] ?? null)
                ? $error['message']
                : (is_string($error['error_data']['details'] ?? null) ? $error['error_data']['details'] : null);

            WhatsAppWebhookEvent::create([
                'event_type' => 'message_status',
                'wamid' => $wamid,
                'status' => $state,
                'recipient' => $recipient !== '' ? PhoneNumber::mask(PhoneNumber::normalize($recipient, '255') ?? $recipient) : null,
                'error_code' => $errorCode,
                'error_title' => $errorTitle,
                'error_message' => $errorMessage,
                'payload' => $status,
            ]);

            if ($wamid === null) {
                continue;
            }

            $message = ApiWhatsAppMessage::query()
                ->where('provider_message_id', $wamid)
                ->first();

            if ($message === null) {
                continue;
            }

            if (in_array($state, ['delivered', 'read'], true)) {
                $message->update([
                    'status' => $state,
                    'error' => null,
                    'api_code' => null,
                ]);
            } elseif ($state === 'failed' && ! in_array($message->status, ['delivered', 'read'], true)) {
                $message->update([
                    'status' => 'failed',
                    'error' => $errorMessage ?? $errorTitle ?? 'Message delivery failed.',
                    'api_code' => $errorCode,
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $value
     */
    private function recordInboundMessages(array $value): void
    {
        foreach ((array) ($value['messages'] ?? []) as $message) {
            if (! is_array($message)) {
                continue;
            }

            $wamid = is_string($message['id'] ?? null) && $message['id'] !== '' ? $message['id'] : null;
            $from = isset($message['from']) ? (string) $message['from'] : '';

            WhatsAppWebhookEvent::create([
                'event_type' => 'inbound_message',
                'wamid' => $wamid,
                'status' => null,
                'recipient' => $from !== '' ? PhoneNumber::mask(PhoneNumber::normalize($from, '255') ?? $from) : null,
                'payload' => $message,
            ]);
        }
    }
}
