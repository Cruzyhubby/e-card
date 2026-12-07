<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_the_super_admin_can_manage_api_clients(): void
    {
        Sanctum::actingAs($this->user('organizer'));

        $this->getJson('/api/admin/api-clients')->assertForbidden();
        $this->postJson('/api/admin/api-clients', ['name' => 'Nope'])->assertForbidden();
    }

    public function test_the_super_admin_creates_a_client_and_sees_the_key_once(): void
    {
        Sanctum::actingAs($this->user('super_admin'));

        $response = $this->postJson('/api/admin/api-clients', ['name' => 'Booking system']);

        $response->assertCreated()
            ->assertJsonPath('client.name', 'Booking system')
            ->assertJsonPath('client.active', true);

        $key = (string) $response->json('key');
        $this->assertStringStartsWith('fh_live_', $key);

        $this->assertDatabaseHas('api_clients', [
            'name' => 'Booking system',
            'key_hash' => hash('sha256', $key),
        ]);
        $this->assertDatabaseMissing('api_clients', ['key_hash' => $key]);
        $this->assertStringNotContainsString($key, (string) json_encode($response->json('client')));
    }

    public function test_revoking_a_client_disables_its_key(): void
    {
        Sanctum::actingAs($this->user('super_admin'));

        $create = $this->postJson('/api/admin/api-clients', ['name' => 'Old bot']);
        $client = ApiClient::query()->firstOrFail();

        $this->deleteJson('/api/admin/api-clients/'.$client->id)
            ->assertOk()
            ->assertJsonPath('client.active', false);

        $this->assertFalse($client->refresh()->active);
        $this->assertNotEmpty($create->json('key'));
    }

    public function test_verify_reports_a_healthy_connection_without_exposing_the_token(): void
    {
        Sanctum::actingAs($this->user('super_admin'));
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'display_phone_number' => '+255 700 000 000',
                'verified_name' => 'Fahari Creative',
                'quality_rating' => 'GREEN',
            ], 200),
        ]);

        $response = $this->postJson('/api/admin/whatsapp/verify');

        $response->assertOk()
            ->assertJsonPath('result.ok', true)
            ->assertJsonPath('result.status', 'verified')
            ->assertJsonPath('result.verified_name', 'Fahari Creative');

        $this->assertStringNotContainsString('test-token', (string) $response->getContent());
    }

    public function test_verify_requires_saved_credentials(): void
    {
        Sanctum::actingAs($this->user('super_admin'));

        $this->postJson('/api/admin/whatsapp/verify')->assertStatus(422);
    }

    public function test_a_test_message_is_blocked_while_the_platform_logs_delivery(): void
    {
        Sanctum::actingAs($this->user('super_admin'));
        Http::fake();

        $this->postJson('/api/admin/whatsapp/test', ['to' => '0712345678'])
            ->assertStatus(409);

        Http::assertNothingSent();
    }

    public function test_a_test_message_is_sent_in_live_mode(): void
    {
        Sanctum::actingAs($this->user('super_admin'));
        $this->liveSettings();

        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEST']]], 200),
        ]);

        $this->postJson('/api/admin/whatsapp/test', ['to' => '0712345678'])
            ->assertOk()
            ->assertJsonPath('sent', true)
            ->assertJsonPath('id', 'wamid.TEST');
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

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'@example.com',
            'password' => 'secret1234',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
        ]);
    }
}
