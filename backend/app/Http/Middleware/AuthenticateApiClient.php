<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = trim((string) $request->header('X-Api-Key'));

        if ($key === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $client = ApiClient::query()
            ->where('key_hash', hash('sha256', $key))
            ->where('active', true)
            ->first();

        if ($client === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $client->forceFill(['last_used_at' => now()])->saveQuietly();
        $request->attributes->set('api_client', $client);

        return $next($request);
    }
}
