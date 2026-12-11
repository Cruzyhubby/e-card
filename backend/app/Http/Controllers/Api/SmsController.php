<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PlatformSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsController extends Controller
{
    private const CACHE_KEY = 'kilakona.sms.balance';

    private const CACHE_SECONDS = 60;

    /**
     * Read-only Kilakona balance shared by every signed-in organizer and the
     * platform admin. Credentials stay server-side; the browser only sees the
     * message count.
     */
    public function balance(Request $request, PlatformSettings $settings): JsonResponse
    {
        $provider = (string) $settings->get('sms.provider', 'log');

        if ($provider !== 'kilakona') {
            return response()->json([
                'configured' => false,
                'provider' => $provider,
                'ok' => false,
                'total_sms' => null,
                'fetched_at' => null,
                'message' => 'SMS delivery is in log mode. The platform admin can enable Kilakona.',
            ]);
        }

        $apiKey = trim((string) $settings->get('sms.api_key', ''));
        $apiSecret = trim((string) $settings->get('sms.api_secret', ''));

        if ($apiKey === '' || $apiSecret === '') {
            return response()->json([
                'configured' => false,
                'provider' => $provider,
                'ok' => false,
                'total_sms' => null,
                'fetched_at' => null,
                'message' => 'Kilakona API credentials are missing.',
            ]);
        }

        if ($request->boolean('fresh')) {
            Cache::forget(self::CACHE_KEY);
        }

        $payload = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, function () use ($settings, $apiKey, $apiSecret): array {
            $baseUrl = rtrim((string) $settings->get('sms.base_url', 'https://messaging.kilakona.co.tz'), '/');
            $path = '/'.ltrim((string) $settings->get('sms.balance_path', '/api/v1/vendor/message/balance'), '/');

            try {
                $response = Http::withHeaders([
                    'api_key' => $apiKey,
                    'api_secret' => $apiSecret,
                ])
                    ->acceptJson()
                    ->timeout(10)
                    ->get($baseUrl.$path);
            } catch (\Throwable $exception) {
                Log::warning('Kilakona balance request failed.', ['error' => $exception->getMessage()]);

                return [
                    'ok' => false,
                    'total_sms' => null,
                    'fetched_at' => null,
                    'message' => 'Could not reach Kilakona. Check the connection and try again.',
                ];
            }

            $json = $response->json();

            if ($response->failed() || ! is_array($json) || ($json['success'] ?? false) !== true) {
                Log::warning('Kilakona balance rejected.', [
                    'status' => $response->status(),
                    'code' => is_array($json) ? ($json['code'] ?? null) : null,
                ]);

                return [
                    'ok' => false,
                    'total_sms' => null,
                    'fetched_at' => null,
                    'message' => 'Kilakona did not accept the balance request. Check the API key and secret.',
                ];
            }

            $total = $json['data']['totalSms'] ?? null;

            if (! is_numeric($total)) {
                return [
                    'ok' => false,
                    'total_sms' => null,
                    'fetched_at' => null,
                    'message' => 'Kilakona returned an unexpected balance response.',
                ];
            }

            return [
                'ok' => true,
                'total_sms' => (int) $total,
                'fetched_at' => now()->toIso8601String(),
                'message' => 'Balance loaded.',
            ];
        });

        return response()->json([
            'configured' => true,
            'provider' => 'kilakona',
            ...$payload,
        ]);
    }
}
