<?php

namespace App\Providers;

use App\Models\ApiClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Outbound WhatsApp API: per-key quotas so one integration cannot
        // exhaust the platform's Meta limits for everyone else.
        RateLimiter::for('whatsapp-api', function (Request $request): Limit {
            $client = $request->attributes->get('api_client');
            $key = $client instanceof ApiClient ? 'client:'.$client->id : 'ip:'.$request->ip();

            return Limit::perMinute(60)
                ->by($key)
                ->response(fn () => response()->json([
                    'message' => 'Too many WhatsApp API requests. Please try again shortly.',
                ], 429));
        });

        RateLimiter::for('login', function (Request $request): array {
            $response = fn () => response()->json([
                'message' => 'Too many login attempts. Please try again later.',
            ], 429);

            $identifier = Str::lower(trim((string) ($request->input('login') ?? $request->input('email'))));

            return [
                Limit::perMinute(5)->by($identifier.'|'.$request->ip())->response($response),
                // Stops credential stuffing across many accounts from one address.
                Limit::perMinute(20)->by($request->ip())->response($response),
            ];
        });
    }
}
