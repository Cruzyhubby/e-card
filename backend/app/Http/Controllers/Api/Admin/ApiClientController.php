<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApiClientController extends Controller
{
    public function index(): JsonResponse
    {
        $clients = ApiClient::query()
            ->orderByDesc('id')
            ->get()
            ->map(fn (ApiClient $client): array => $client->toPublicArray());

        return response()->json(['clients' => $clients]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100'],
        ]);

        [$plain, $hash, $prefix] = ApiClient::issueKey();

        $client = ApiClient::create([
            'name' => trim($data['name']),
            'key_hash' => $hash,
            'key_prefix' => $prefix,
            'active' => true,
            'created_by' => $request->user()?->id,
        ]);

        AuditLogger::record(
            'api_client.created',
            "WhatsApp API client \"{$client->name}\" was created.",
            'ApiClient',
            $client->id
        );

        return response()->json([
            'client' => $client->toPublicArray(),
            // Shown exactly once; only the hash is stored.
            'key' => $plain,
        ], 201);
    }

    public function destroy(ApiClient $apiClient): JsonResponse
    {
        $apiClient->update(['active' => false]);

        AuditLogger::record(
            'api_client.revoked',
            "WhatsApp API client \"{$apiClient->name}\" was revoked.",
            'ApiClient',
            $apiClient->id
        );

        return response()->json(['client' => $apiClient->toPublicArray()]);
    }
}
