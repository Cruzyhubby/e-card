<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicInvitationPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_invitation_page_offers_png_download_and_is_never_cached(): void
    {
        $guest = $this->guest();

        $response = $this->get('/i/'.$guest->qr_token);

        $response->assertOk()
            ->assertSee('Download e-card (PNG)')
            ->assertSee('js/invitation-download.js', false);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $policy = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString("'unsafe-inline'", $policy);
        $this->assertSame(1, preg_match("#style-src 'self' 'nonce-([^']+)'#", $policy, $match));
        $this->assertGreaterThanOrEqual(1, substr_count((string) $response->getContent(), 'nonce="'.$match[1].'"'));

        $second = $this->get('/i/'.$guest->qr_token);
        $secondPolicy = (string) $second->headers->get('Content-Security-Policy');
        $this->assertSame(1, preg_match("#style-src 'self' 'nonce-([^']+)'#", $secondPolicy, $secondMatch));
        $this->assertNotSame($match[1], $secondMatch[1]);
    }

    public function test_legacy_svg_download_links_open_the_png_page(): void
    {
        $guest = $this->guest();

        $this->get('/api/invitations/'.$guest->qr_token.'/ecard.svg?download=1')
            ->assertRedirect('/i/'.$guest->qr_token);
    }

    public function test_the_svg_is_still_served_for_rendering_in_the_page(): void
    {
        $guest = $this->guest();

        $this->get('/api/invitations/'.$guest->qr_token.'/ecard.svg')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml; charset=UTF-8');
    }

    private function guest(): Guest
    {
        $organizer = User::create([
            'name' => 'Amara Okafor',
            'email' => 'amara@example.com',
            'password' => 'secret1234',
            'role' => 'organizer',
            'status' => 'active',
            'must_change_password' => false,
        ]);

        $event = Event::create([
            'user_id' => $organizer->id,
            'title' => 'Gala Night',
            'category' => 'Gala',
            'host_name' => 'Amara',
            'event_date' => '2026-12-31',
            'start_time' => '18:00',
            'venue' => 'City Hall',
            'total_seats' => 100,
            'total_tables' => 10,
        ]);

        return Guest::create([
            'event_id' => $event->id,
            'name' => 'Adaeze Nwosu',
            'status' => 'sent',
            'card_type' => 'vip',
        ]);
    }
}