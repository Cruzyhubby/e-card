<?php

namespace Tests\Feature;

use App\Models\ApiClient;
use App\Models\ApiWhatsAppMessage;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WhatsAppWebhookTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_verification_handshake_returns_the_challenge(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=123456')
            ->assertOk()
            ->assertSeeText('123456');
    }

    public function test_the_verification_handshake_rejects_a_wrong_token(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=123456')
            ->assertForbidden();
    }

    public function test_the_first_handshake_enrolls_the_verify_token_and_locks_it(): void
    {
        $enrolled = 'fahari-webhook-'.bin2hex(random_bytes(8));

        $this->get('/api/whatsapp/webhook/'.$enrolled.'?hub.mode=subscribe&hub.verify_token='.$enrolled.'&hub.challenge=999')
            ->assertOk()
            ->assertSeeText('999');

        $this->assertSame($enrolled, app(PlatformSettings::class)->get('whatsapp.webhook_verify_token'));

        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=another-token-value-123&hub.challenge=999')
            ->assertForbidden();

        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.$enrolled.'&hub.challenge=999')
            ->assertOk();
    }

    public function test_the_first_handshake_rejects_a_weak_token(): void
    {
        $this->get('/api/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=short&hub.challenge=999')
            ->assertForbidden();

        $this->assertSame('', app(PlatformSettings::class)->get('whatsapp.webhook_verify_token'));
    }

    public function test_a_delivered_status_is_stored_and_updates_the_sent_message(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);
        [$message, $plain] = $this->apiMessage('wamid.ABC');

        $payload = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '2969901533368977',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'statuses' => [[
                            'id' => 'wamid.ABC',
                            'status' => 'delivered',
                            'timestamp' => '1797500000',
                            'recipient_id' => '255712345678',
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/api/whatsapp/webhook?token=verify-me', $payload)
            ->assertOk();

        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'event_type' => 'message_status',
            'wamid' => 'wamid.ABC',
            'status' => 'delivered',
            'recipient' => '********5678',
            'error_code' => null,
        ]);

        $this->assertSame('delivered', $message->refresh()->status);

        // Replaying the same Idempotency-Key now reports success, not a failure.
        $this->withHeaders([
            'X-Api-Key' => $plain,
            'Idempotency-Key' => 'order-1',
        ])->postJson('/api/whatsapp/messages', ['to' => '0712345678', 'text' => 'Habari'])
            ->assertOk()
            ->assertJsonPath('status', 'delivered')
            ->assertJsonPath('replayed', true);
    }

    public function test_a_failed_status_stores_the_error_and_marks_the_message_failed(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);
        [$message] = $this->apiMessage('wamid.FAIL');

        $payload = [
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'statuses' => [[
                            'id' => 'wamid.FAIL',
                            'status' => 'failed',
                            'recipient_id' => '255712345678',
                            'errors' => [[
                                'code' => 131026,
                                'title' => 'Message undeliverable',
                                'message' => 'Message could not be delivered.',
                            ]],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/api/whatsapp/webhook?token=verify-me', $payload)->assertOk();

        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'wamid' => 'wamid.FAIL',
            'status' => 'failed',
            'error_code' => 131026,
            'error_title' => 'Message undeliverable',
            'error_message' => 'Message could not be delivered.',
        ]);

        $message->refresh();
        $this->assertSame('failed', $message->status);
        $this->assertSame(131026, $message->api_code);
    }

    public function test_an_inbound_message_is_stored(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $payload = [
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messages' => [[
                            'from' => '255712345678',
                            'id' => 'wamid.IN',
                            'type' => 'text',
                            'text' => ['body' => 'Ndiyo'],
                        ]],
                    ],
                ]],
            ]],
        ];

        $this->postJson('/api/whatsapp/webhook?token=verify-me', $payload)->assertOk();

        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'event_type' => 'inbound_message',
            'wamid' => 'wamid.IN',
            'recipient' => '********5678',
        ]);
    }

    public function test_the_shared_token_can_also_travel_in_the_callback_path(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $this->postJson('/api/whatsapp/webhook/verify-me', [
            'entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.PATH', 'status' => 'delivered']]]]]]],
        ])->assertOk();

        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'wamid' => 'wamid.PATH',
            'status' => 'delivered',
        ]);
    }

    public function test_a_delivery_without_the_shared_token_is_rejected(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $this->postJson('/api/whatsapp/webhook', [
            'entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.NO', 'status' => 'delivered']]]]]]],
        ])->assertForbidden();

        $this->assertDatabaseCount('whatsapp_webhook_events', 0);
    }

    public function test_the_app_secret_signature_is_enforced_when_configured(): void
    {
        $this->settings([
            'whatsapp.webhook_verify_token' => 'verify-me',
            'whatsapp.app_secret' => 'app-secret',
        ]);

        $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.SIG', 'status' => 'read']]]]]]]]);

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'app-secret'),
        ], $body)->assertOk();

        $this->assertDatabaseHas('whatsapp_webhook_events', [
            'wamid' => 'wamid.SIG',
            'status' => 'read',
        ]);

        $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => 'sha256=bad',
        ], $body)->assertForbidden();
    }

    public function test_only_the_super_admin_can_read_webhook_events(): void
    {
        $this->settings(['whatsapp.webhook_verify_token' => 'verify-me']);

        $this->postJson('/api/whatsapp/webhook?token=verify-me', [
            'entry' => [['changes' => [['value' => ['statuses' => [['id' => 'wamid.ADM', 'status' => 'delivered', 'recipient_id' => '255712345678']]]]]]],
        ])->assertOk();

        Sanctum::actingAs($this->user('organizer'));
        $this->getJson('/api/admin/whatsapp/webhook-events')->assertForbidden();

        Sanctum::actingAs($this->user('super_admin'));
        $response = $this->getJson('/api/admin/whatsapp/webhook-events')
            ->assertOk()
            ->assertJsonPath('data.0.wamid', 'wamid.ADM')
            ->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonPath('data.0.recipient', '********5678');

        $this->assertStringNotContainsString('255712345678', (string) $response->getContent());
        $this->assertStringNotContainsString('payload', (string) $response->getContent());
    }

    /**
     * @param  array<string, string>  $values
     */
    private function settings(array $values): void
    {
        app(PlatformSettings::class)->update($values);
    }

    /**
     * @return array{0: ApiWhatsAppMessage, 1: string}
     */
    private function apiMessage(string $wamid): array
    {
        [$plain, $hash, $prefix] = ApiClient::issueKey();

        $client = ApiClient::create([
            'name' => 'Booking system',
            'key_hash' => $hash,
            'key_prefix' => $prefix,
            'active' => true,
        ]);

        $message = ApiWhatsAppMessage::create([
            'api_client_id' => $client->id,
            'idempotency_key' => 'order-1',
            'recipient' => '********5678',
            'message_type' => 'text',
            'status' => 'sent',
            'provider_message_id' => $wamid,
        ]);

        return [$message, $plain];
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
