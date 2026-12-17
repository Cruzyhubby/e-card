<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\ApiWhatsAppMessage;
use App\Services\AuditLogger;
use App\Services\PlatformSettings;
use App\Services\WhatsApp\WhatsAppApiException;
use App\Services\WhatsApp\WhatsAppClient;
use App\Support\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Throwable;

class WhatsAppApiController extends Controller
{
    public function store(Request $request, PlatformSettings $settings): JsonResponse
    {
        /** @var ApiClient $client */
        $client = $request->attributes->get('api_client');

        $data = $request->validate([
            'to' => ['required', 'string', 'min:8', 'max:32'],
            'text' => ['nullable', 'string', 'min:1', 'max:4096'],
            'preview_url' => ['sometimes', 'boolean'],
            'template' => ['nullable', 'array'],
            'template.name' => ['required_with:template', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
            'template.language' => ['required_with:template', 'string', 'max:16', 'regex:/^[a-z]{2,3}(?:_[A-Z]{2})?$/'],
            'template.body_params' => ['sometimes', 'array', 'max:10'],
            'template.body_params.*' => ['nullable'],
            'template.header_image_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'starts_with:https://'],
        ]);

        $bodyParams = [];

        foreach ($data['template']['body_params'] ?? [] as $index => $param) {
            $text = is_scalar($param) ? (string) $param : '';

            if (! is_scalar($param) || mb_strlen($text) > 1024) {
                throw ValidationException::withMessages([
                    "template.body_params.{$index}" => 'Each template parameter must be a string or number of at most 1024 characters.',
                ]);
            }

            $bodyParams[] = $text;
        }

        $hasText = isset($data['text']) && $data['text'] !== '';
        $hasTemplate = isset($data['template']);

        if ($hasText === $hasTemplate) {
            throw ValidationException::withMessages([
                'text' => 'Provide exactly one of text or template.',
            ]);
        }

        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));

        if ($idempotencyKey !== '' && ! preg_match('/^[A-Za-z0-9._:-]{1,100}$/', $idempotencyKey)) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'The Idempotency-Key header may only contain letters, numbers, dot, underscore, colon and dash (max 100).',
            ]);
        }

        if ($idempotencyKey !== '') {
            $existing = ApiWhatsAppMessage::query()
                ->where('api_client_id', $client->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $this->replay($existing);
            }
        }

        $driver = (string) $settings->get('messaging.driver', (string) config('eclat.messaging_driver', 'log'));

        if ($driver !== 'live') {
            return response()->json([
                'message' => 'WhatsApp delivery is disabled while the platform runs in log mode.',
            ], 409);
        }

        $token = trim((string) $settings->get('whatsapp.token', ''));
        $phoneNumberId = trim((string) $settings->get('whatsapp.phone_number_id', ''));

        if ($token === '' || $phoneNumberId === '') {
            return response()->json([
                'message' => 'WhatsApp credentials are not configured.',
            ], 503);
        }

        $countryCode = trim((string) $settings->get('sms.country_code', '255'));
        $phone = PhoneNumber::normalize($data['to'], $countryCode !== '' ? $countryCode : '255');

        if ($phone === null) {
            throw ValidationException::withMessages([
                'to' => 'The recipient number is not a valid international phone number.',
            ]);
        }

        $type = $hasTemplate ? 'template' : 'text';
        $templateName = $hasTemplate ? (string) $data['template']['name'] : null;

        try {
            $record = ApiWhatsAppMessage::create([
                'api_client_id' => $client->id,
                'idempotency_key' => $idempotencyKey !== '' ? $idempotencyKey : null,
                'recipient' => PhoneNumber::mask($phone),
                'message_type' => $type,
                'template_name' => $templateName,
                'status' => 'queued',
            ]);
        } catch (QueryException $exception) {
            // A concurrent request with the same Idempotency-Key won the race.
            $existing = ApiWhatsAppMessage::query()
                ->where('api_client_id', $client->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $this->replay($existing);
            }

            throw $exception;
        }

        $version = trim((string) $settings->get('whatsapp.api_version', 'v21.0'));

        try {
            $whatsapp = new WhatsAppClient($token, $phoneNumberId, $version);

            $messageId = $hasTemplate
                ? $whatsapp->sendTemplate(
                    $phone,
                    (string) $data['template']['name'],
                    (string) $data['template']['language'],
                    $bodyParams,
                    null,
                    $data['template']['header_image_url'] ?? null,
                )
                : $whatsapp->sendText(
                    $phone,
                    (string) $data['text'],
                    (bool) ($data['preview_url'] ?? true),
                );

            $record->update([
                'status' => 'sent',
                'provider_message_id' => $messageId,
                'error' => null,
                'api_code' => null,
            ]);

            AuditLogger::record(
                'whatsapp.api_sent',
                "API client \"{$client->name}\" sent a WhatsApp {$type} message.",
                'ApiClient',
                $client->id,
                ['type' => $type]
            );

            return response()->json([
                'id' => $messageId,
                'status' => 'sent',
                'type' => $type,
            ], 201);
        } catch (WhatsAppApiException $exception) {
            $record->update([
                'status' => 'failed',
                'error' => $exception->friendlyMessage(),
                'api_code' => $exception->apiCode,
            ]);

            AuditLogger::record(
                'whatsapp.api_failed',
                "API client \"{$client->name}\" WhatsApp {$type} send failed with code ".($exception->apiCode ?? 'unknown').'.',
                'ApiClient',
                $client->id,
                ['type' => $type, 'api_code' => $exception->apiCode]
            );

            return response()->json([
                'message' => $exception->friendlyMessage(),
                'error' => [
                    'code' => $exception->apiCode,
                    'subcode' => $exception->apiSubcode,
                    'fbtrace_id' => $exception->fbtraceId,
                ],
            ], 502);
        } catch (InvalidArgumentException $exception) {
            $record->update(['status' => 'failed', 'error' => $exception->getMessage()]);

            return response()->json(['message' => $exception->getMessage()], 503);
        } catch (Throwable $exception) {
            $record->update(['status' => 'failed', 'error' => 'Unexpected delivery error.']);

            throw $exception;
        }
    }

    private function replay(ApiWhatsAppMessage $message): JsonResponse
    {
        $base = [
            'id' => $message->provider_message_id,
            'status' => $message->status,
            'type' => $message->message_type,
            'replayed' => true,
        ];

        if (in_array($message->status, ['sent', 'delivered', 'read'], true)) {
            return response()->json($base, 200);
        }

        if ($message->status === 'queued') {
            return response()->json([
                'message' => 'A request with this Idempotency-Key is still being processed.',
                'replayed' => true,
            ], 409);
        }

        return response()->json([
            'message' => $message->error,
            'error' => ['code' => $message->api_code],
            'replayed' => true,
        ], 502);
    }
}
