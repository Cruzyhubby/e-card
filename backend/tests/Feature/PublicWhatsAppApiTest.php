<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicWhatsAppApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_missing_api_key_is_rejected(): void
    {
        Http::fake();

        $this->postJson('/api/whatsapp/messages', ['to' => '0712345678', 'text' => 'Habari'])
            ->assertStatus(401)
            ->assertJsonPath('message', 'Unauthenticated.');

        Http::assertNothingSent();
    }

    public function test_a_revoked_api_key_is_rejected(): void
    {
        [, $plain] = $this->apiClient(active: false);
        Http::fake();

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', ['to' => '0712345678', 'text' => 'Habari'])
            ->assertStatus(401);
    }

    public function test_a_text_message_is_sent_and_recorded(): void
    {
        [$client, $plain] = $this->apiClient();
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.API']]], 200),
        ]);

        $response = $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', [
                'to' => '0712 345 678',
                'text' => 'Habari Amina',
            ]);

        $response->assertCreated()
            ->assertJsonPath('id', 'wamid.API')
            ->assertJsonPath('status', 'sent')
            ->assertJsonPath('type', 'text');

        Http::assertSent(fn (Request $request): bool => $request['type'] === 'text'
            && $request['to'] === '255712345678'
            && $request['text']['body'] === 'Habari Amina');

        $this->assertDatabaseHas('api_whatsapp_messages', [
            'api_client_id' => $client->id,
            'message_type' => 'text',
            'status' => 'sent',
            'provider_message_id' => 'wamid.API',
            'recipient' => '********5678',
        ]);

        $this->assertNotNull($client->refresh()->last_used_at);
    }

    public function test_a_template_message_supports_an_image_header_link(): void
    {
        [, $plain] = $this->apiClient();
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL']]], 200),
        ]);

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', [
                'to' => '+255 712 345 678',
                'template' => [
                    'name' => 'fahari_invitation',
                    'language' => 'en_US',
                    'body_params' => ['Amina', 'Gala Night', 6, 'ABCD-1234', 'https://example.test/i/abc'],
                    'header_image_url' => 'https://example.test/card.png',
                ],
            ])
            ->assertCreated()
            ->assertJsonPath('type', 'template');

        Http::assertSent(function (Request $request): bool {
            $components = $request['template']['components'] ?? [];

            return $request['type'] === 'template'
                && $components[0]['parameters'][0]['image']['link'] === 'https://example.test/card.png'
                && $components[1]['parameters'][2]['text'] === '6';
        });
    }

    public function test_exactly_one_of_text_or_template_is_required(): void
    {
        [, $plain] = $this->apiClient();
        $this->liveSettings();
        Http::fake();

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', ['to' => '0712345678'])
            ->assertStatus(422);

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', [
                'to' => '0712345678',
                'text' => 'Habari',
                'template' => ['name' => 'fahari_invitation', 'language' => 'en_US'],
            ])
            ->assertStatus(422);
    }

    public function test_an_idempotency_key_replays_the_first_result_without_sending_twice(): void
    {
        [, $plain] = $this->apiClient();
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.ONCE']]], 200),
        ]);

        $headers = ['X-Api-Key' => $plain, 'Idempotency-Key' => 'invite-0001'];
        $payload = ['to' => '0712345678', 'text' => 'Habari'];

        $this->withHeaders($headers)->postJson('/api/whatsapp/messages', $payload)
            ->assertCreated()
            ->assertJsonPath('id', 'wamid.ONCE');

        $this->withHeaders($headers)->postJson('/api/whatsapp/messages', $payload)
            ->assertOk()
            ->assertJsonPath('id', 'wamid.ONCE')
            ->assertJsonPath('replayed', true);

        Http::assertSentCount(1);
        $this->assertDatabaseCount('api_whatsapp_messages', 1);
    }

    public function test_meta_authentication_errors_return_502_with_the_code(): void
    {
        [, $plain] = $this->apiClient();
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Authentication Error', 'code' => 190, 'type' => 'OAuthException'],
            ], 401),
        ]);

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', ['to' => '0712345678', 'text' => 'Habari'])
            ->assertStatus(502)
            ->assertJsonPath('error.code', 190);

        $this->assertDatabaseHas('api_whatsapp_messages', [
            'status' => 'failed',
            'api_code' => 190,
        ]);
    }

    public function test_log_mode_blocks_public_sends(): void
    {
        [, $plain] = $this->apiClient();
        Http::fake();

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', ['to' => '0712345678', 'text' => 'Habari'])
            ->assertStatus(409);

        Http::assertNothingSent();
    }

    public function test_an_invalid_recipient_is_rejected(): void
    {
        [, $plain] = $this->apiClient();
        $this->liveSettings();
        Http::fake();

        $this->withHeaders(['X-Api-Key' => $plain])
            ->postJson('/api/whatsapp/messages', ['to' => '12', 'text' => 'Habari'])
            ->assertStatus(422);
    }

    /**
     * @return array{0: ApiClient, 1: string}
     */
    private function apiClient(bool $active = true): array
    {
        [$plain, $hash, $prefix] = ApiClient::issueKey();

        $client = ApiClient::create([
            'name' => 'Test integration',
            'key_hash' => $hash,
            'key_prefix' => $prefix,
            'active' => $active,
        ]);

        return [$client, $plain];
    }

    private function liveSettings(): void
    {
        app(PlatformSettings::class)->update([
            'messaging.driver' => 'live',
            'whatsapp.phone_number_id' => '1196413973562290',
            'whatsapp.token' => 'test-token',
            'sms.country_code' => '255',
        ]);
    }
}
