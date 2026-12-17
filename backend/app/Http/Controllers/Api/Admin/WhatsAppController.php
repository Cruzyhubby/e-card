<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\WhatsAppWebhookEvent;
use App\Services\AuditLogger;
use App\Services\PlatformSettings;
use App\Services\WhatsApp\WhatsAppApiException;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class WhatsAppController extends Controller
{
    public function verify(PlatformSettings $settings): JsonResponse
    {
        [$token, $phoneNumberId, $version] = $this->credentials($settings);

        if ($token === '' || $phoneNumberId === '') {
            return response()->json([
                'message' => 'Save the phone number ID and access token before verifying.',
            ], 422);
        }

        try {
            $result = (new WhatsAppClient($token, $phoneNumberId, $version))->verify();
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        AuditLogger::record(
            'whatsapp.verify_checked',
            'WhatsApp connection check returned '.$result['status'].'.',
            'PlatformSettings',
            null,
            ['status' => $result['status'], 'api_code' => $result['api_code'] ?? null]
        );

        return response()->json(['result' => $result]);
    }

    public function test(Request $request, PlatformSettings $settings): JsonResponse
    {
        $data = $request->validate([
            'to' => ['required', 'string', 'min:8', 'max:32'],
        ]);

        $driver = (string) $settings->get('messaging.driver', (string) config('eclat.messaging_driver', 'log'));

        if ($driver !== 'live') {
            return response()->json([
                'message' => 'Switch the delivery mode to live before sending a test message.',
            ], 409);
        }

        [$token, $phoneNumberId, $version] = $this->credentials($settings);

        if ($token === '' || $phoneNumberId === '') {
            return response()->json([
                'message' => 'Save the phone number ID and access token before sending a test.',
            ], 503);
        }

        $countryCode = trim((string) $settings->get('sms.country_code', '255'));
        $phone = PhoneNumber::normalize($data['to'], $countryCode !== '' ? $countryCode : '255');

        if ($phone === null) {
            return response()->json(['message' => 'The recipient number is not valid.'], 422);
        }

        try {
            $messageId = (new WhatsAppClient($token, $phoneNumberId, $version))
                ->sendText($phone, 'Fahari test message: your WhatsApp connection is working.');
        } catch (WhatsAppApiException $exception) {
            return response()->json([
                'message' => $exception->friendlyMessage(),
                'error' => ['code' => $exception->apiCode],
            ], 502);
        } catch (InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        AuditLogger::record(
            'whatsapp.test_sent',
            'A WhatsApp test message was sent to a number ending '.substr($phone, -4).'.',
            'PlatformSettings',
            null,
            ['api_code' => null]
        );

        return response()->json(['sent' => true, 'id' => $messageId]);
    }

    public function events(Request $request): JsonResponse
    {
        $limit = min(200, max(1, (int) $request->query('limit', 50)));

        $events = WhatsAppWebhookEvent::query()
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return response()->json([
            'data' => $events->map(fn (WhatsAppWebhookEvent $event): array => [
                'id' => (int) $event->id,
                'event_type' => $event->event_type,
                'wamid' => $event->wamid,
                'status' => $event->status,
                'recipient' => $event->recipient,
                'error_code' => $event->error_code !== null ? (int) $event->error_code : null,
                'error_title' => $event->error_title,
                'error_message' => $event->error_message,
                'created_at' => $event->created_at?->toIso8601String(),
            ]),
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function credentials(PlatformSettings $settings): array
    {
        return [
            trim((string) $settings->get('whatsapp.token', '')),
            trim((string) $settings->get('whatsapp.phone_number_id', '')),
            trim((string) $settings->get('whatsapp.api_version', 'v21.0')),
        ];
    }
}
