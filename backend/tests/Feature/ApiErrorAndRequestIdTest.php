<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorAndRequestIdTest extends TestCase
{
    public function test_api_responses_carry_a_request_id(): void
    {
        $response = $this->getJson('/api/ping');

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/^[0-9A-HJKMNP-TV-Z]{26}$/',
            (string) $response->headers->get('X-Request-Id')
        );
    }

    public function test_error_responses_carry_the_same_request_id_header(): void
    {
        $response = $this->getJson('/api/does-not-exist');

        $response->assertNotFound();
        $this->assertNotEmpty($response->headers->get('X-Request-Id'));
    }

    public function test_api_responses_are_not_cacheable_or_indexable(): void
    {
        $response = $this->getJson('/api/ping');

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
    }

    public function test_unexpected_api_failures_hide_internals_in_production_mode(): void
    {
        Route::middleware('api')->get('/api/__test/boom', function (): void {
            throw new RuntimeException('database password is hunter2');
        });

        config(['app.debug' => false]);

        $response = $this->getJson('/api/__test/boom');

        $response->assertStatus(500)
            ->assertJsonPath('message', 'Server error.');

        $this->assertStringNotContainsString('hunter2', (string) $response->getContent());
        $this->assertNotEmpty($response->json('request_id'));
        $this->assertSame(
            $response->json('request_id'),
            $response->headers->get('X-Request-Id')
        );
    }
}
