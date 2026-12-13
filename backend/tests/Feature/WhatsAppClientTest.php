<?php

namespace Tests\Feature;

use App\Services\WhatsApp\WhatsAppApiException;
use App\Services\WhatsApp\WhatsAppClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppClientTest extends TestCase
{
    public function test_a_text_message_is_posted_with_the_bearer_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TEXT']]], 200),
        ]);

        $id = $this->client()->sendText('255700000000', 'Habari Amina');

        $this->assertSame('wamid.TEXT', $id);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://graph.facebook.com/v21.0/123456/messages'
            && $request->hasHeader('Authorization', 'Bearer test-token')
            && $request['type'] === 'text'
            && $request['to'] === '255700000000'
            && $request['text']['body'] === 'Habari Amina');
    }

    public function test_a_template_message_carries_the_image_header_and_body_parameters(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.TPL']]], 200),
        ]);

        $id = $this->client()->sendTemplate(
            '255700000000',
            'fahari_invitation',
            'en_US',
            ['Amina', 'Gala Night', '6', 'ABCD-1234', 'https://example.test/i/abc'],
            'MEDIA-9'
        );

        $this->assertSame('wamid.TPL', $id);

        Http::assertSent(function (Request $request): bool {
            if ($request['type'] !== 'template') {
                return false;
            }

            $template = $request['template'];
            $components = $template['components'] ?? [];

            return $template['name'] === 'fahari_invitation'
                && $template['language']['code'] === 'en_US'
                && $components[0]['type'] === 'header'
                && $components[0]['parameters'][0]['image']['id'] === 'MEDIA-9'
                && $components[1]['type'] === 'body'
                && count($components[1]['parameters']) === 5
                && $components[1]['parameters'][0]['text'] === 'Amina'
                && $components[1]['parameters'][3]['text'] === 'ABCD-1234';
        });
    }

    public function test_an_expired_token_surfaces_code_190_with_a_friendly_message(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'Authentication Error',
                    'code' => 190,
                    'type' => 'OAuthException',
                    'fbtrace_id' => 'TRACE123',
                ],
            ], 401),
        ]);

        try {
            $this->client()->sendText('255700000000', 'Hello');
            $this->fail('Expected a WhatsAppApiException.');
        } catch (WhatsAppApiException $exception) {
            $this->assertSame(190, $exception->apiCode);
            $this->assertSame('TRACE123', $exception->fbtraceId);
            $this->assertStringContainsString('invalid or expired', $exception->friendlyMessage());
        }

        Http::assertSentCount(1);
    }

    public function test_rate_limits_are_retried_and_then_succeed(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::sequence()
                ->push(['error' => ['message' => 'rate', 'code' => 130429]], 429)
                ->push(['messages' => [['id' => 'wamid.RETRY']]], 200),
        ]);

        $id = $this->client()->sendText('255700000000', 'Hello');

        $this->assertSame('wamid.RETRY', $id);
        Http::assertSentCount(2);
    }

    public function test_validation_errors_are_not_retried(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Invalid parameter', 'code' => 100],
            ], 400),
        ]);

        try {
            $this->client()->sendText('255700000000', 'Hello');
            $this->fail('Expected a WhatsAppApiException.');
        } catch (WhatsAppApiException $exception) {
            $this->assertSame(100, $exception->apiCode);
        }

        Http::assertSentCount(1);
    }

    public function test_verify_reports_a_readable_phone_number(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'display_phone_number' => '+255 700 000 000',
                'verified_name' => 'Fahari Creative',
                'quality_rating' => 'GREEN',
            ], 200),
        ]);

        $result = $this->client()->verify();

        $this->assertTrue($result['ok']);
        $this->assertSame('verified', $result['status']);
        $this->assertSame('Fahari Creative', $result['verified_name']);
    }

    public function test_verify_reports_an_expired_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Authentication Error', 'code' => 190, 'type' => 'OAuthException'],
            ], 401),
        ]);

        $result = $this->client()->verify();

        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_token', $result['status']);
    }

    public function test_a_disabled_account_surfaces_a_clear_unavailable_message(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'Unsupported post request. Object does not exist or cannot be loaded.',
                    'code' => 100,
                    'error_subcode' => 33,
                    'type' => 'GraphMethodException',
                    'fbtrace_id' => 'TRACE33',
                ],
            ], 400),
        ]);

        try {
            $this->client()->uploadMedia('png-bytes');
            $this->fail('Expected a WhatsAppApiException.');
        } catch (WhatsAppApiException $exception) {
            $this->assertSame(100, $exception->apiCode);
            $this->assertSame(33, $exception->apiSubcode);
            $this->assertStringContainsString('media upload error', $exception->friendlyMessage());
            $this->assertStringContainsString('disabled or restricted', $exception->friendlyMessage());
            $this->assertStringContainsString('TRACE33', $exception->friendlyMessage());
        }
    }

    public function test_verify_reports_a_disabled_account(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => [
                    'message' => 'Unsupported get request. Object cannot be loaded.',
                    'code' => 100,
                    'error_subcode' => 33,
                    'type' => 'GraphMethodException',
                ],
            ], 400),
        ]);

        $result = $this->client()->verify();

        $this->assertFalse($result['ok']);
        $this->assertSame('account_unavailable', $result['status']);
        $this->assertStringContainsString('disabled or restricted', $result['message']);
    }

    public function test_verify_treats_a_missing_read_permission_as_a_valid_send_token(): void
    {
        Http::fake([
            'graph.facebook.com/*' => Http::response([
                'error' => ['message' => 'Unsupported get request.', 'code' => 100, 'type' => 'GraphMethodException'],
            ], 400),
        ]);

        $result = $this->client()->verify();

        $this->assertTrue($result['ok']);
        $this->assertSame('valid_limited', $result['status']);
    }

    private function client(): WhatsAppClient
    {
        return new WhatsAppClient('test-token', '123456', 'v21.0');
    }
}
