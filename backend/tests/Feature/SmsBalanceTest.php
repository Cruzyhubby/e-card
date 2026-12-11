<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SmsBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_organizers_can_read_the_kilakona_balance(): void
    {
        Sanctum::actingAs($this->user('organizer'));
        $this->kilakonaSettings();

        Http::fake([
            'messaging.kilakona.co.tz/*' => Http::response([
                'code' => 200,
                'data' => ['totalSms' => 321],
                'success' => true,
                'message' => 'Balance',
            ], 200),
        ]);

        $this->getJson('/api/messaging/sms/balance')
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('provider', 'kilakona')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('total_sms', 321);

        Http::assertSent(fn ($request) => $request->url() === 'https://messaging.kilakona.co.tz/api/v1/vendor/message/balance'
            && $request->hasHeader('api_key', 'test-key')
            && $request->hasHeader('api_secret', 'test-secret'));
    }

    public function test_the_super_admin_can_read_the_same_balance(): void
    {
        Sanctum::actingAs($this->user('super_admin'));
        $this->kilakonaSettings();

        Http::fake([
            'messaging.kilakona.co.tz/*' => Http::response([
                'data' => ['totalSms' => 17],
                'success' => true,
            ], 200),
        ]);

        $this->getJson('/api/messaging/sms/balance')
            ->assertOk()
            ->assertJsonPath('total_sms', 17);
    }

    public function test_log_mode_reports_that_no_gateway_balance_exists(): void
    {
        Sanctum::actingAs($this->user('organizer'));
        Http::fake();

        $this->getJson('/api/messaging/sms/balance')
            ->assertOk()
            ->assertJsonPath('configured', false)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('total_sms', null);

        Http::assertNothingSent();
    }

    public function test_gateway_failures_do_not_leak_credentials(): void
    {
        Sanctum::actingAs($this->user('organizer'));
        $this->kilakonaSettings();

        Http::fake([
            'messaging.kilakona.co.tz/*' => Http::response(['success' => false, 'message' => 'Unauthorized'], 401),
        ]);

        $response = $this->getJson('/api/messaging/sms/balance');

        $response->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('ok', false)
            ->assertJsonPath('total_sms', null);

        $this->assertStringNotContainsString('test-key', (string) $response->getContent());
        $this->assertStringNotContainsString('test-secret', (string) $response->getContent());
    }

    public function test_guests_cannot_read_the_balance(): void
    {
        $this->getJson('/api/messaging/sms/balance')->assertUnauthorized();
    }

    private function kilakonaSettings(): void
    {
        app(PlatformSettings::class)->update([
            'messaging.driver' => 'live',
            'sms.provider' => 'kilakona',
            'sms.api_key' => 'test-key',
            'sms.api_secret' => 'test-secret',
        ]);
    }

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role).' User',
            'email' => $role.'-balance@example.com',
            'password' => 'secret1234',
            'role' => $role,
            'status' => 'active',
            'must_change_password' => false,
        ]);
    }
}
