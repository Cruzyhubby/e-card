<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TicketCodeCheckInTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_guest_gets_a_short_unique_ticket_number(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);

        $first = $this->guest($event, 'Chiamaka Balogun');
        $second = $this->guest($event, 'Jonathan Kajanja');

        $this->assertMatchesRegularExpression('/^[0-9A-Z]{8}$/', $first->ticket_code);
        $this->assertSame(0, preg_match('/[ILOU]/', $first->ticket_code), 'Ambiguous letters must not appear.');
        $this->assertNotSame($first->ticket_code, $second->ticket_code);
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{4}-[0-9A-Z]{4}$/', $first->ticket_number);
    }

    public function test_the_short_ticket_number_checks_a_guest_in_and_blocks_reuse(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $guest = $this->guest($event);

        Sanctum::actingAs($organizer);

        // Typed by hand: lowercase, spaces instead of the dash.
        $typed = strtolower(str_replace('-', ' ', $guest->ticket_number));

        $this->postJson('/api/check-in/verify', ['token' => $typed])
            ->assertOk()
            ->assertJsonPath('status', 'VALID')
            ->assertJsonPath('guest.ticket_number', $guest->ticket_number);

        $this->postJson('/api/check-in/verify', ['token' => $typed])
            ->assertOk()
            ->assertJsonPath('status', 'ALREADY_CHECKED_IN');
    }

    public function test_the_qr_link_still_checks_in_the_guest(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $guest = $this->guest($event);

        Sanctum::actingAs($organizer);

        $this->postJson('/api/check-in/verify', ['token' => $guest->invitation_url])
            ->assertOk()
            ->assertJsonPath('status', 'VALID');

        $this->assertSame('checked_in', $guest->refresh()->status);
    }

    public function test_an_unknown_ticket_number_is_denied(): void
    {
        $organizer = $this->organizer();
        $this->event($organizer);

        Sanctum::actingAs($organizer);

        $this->postJson('/api/check-in/verify', ['token' => Guest::generateTicketCode()])
            ->assertOk()
            ->assertJsonPath('status', 'DENIED');
    }

    private function organizer(): User
    {
        return User::create([
            'name' => 'Amara Okafor',
            'email' => 'amara@example.com',
            'password' => 'secret1234',
            'role' => 'organizer',
            'status' => 'active',
            'must_change_password' => false,
        ]);
    }

    private function event(User $organizer): Event
    {
        return Event::create([
            'user_id' => $organizer->id,
            'title' => 'Gala Night',
            'category' => 'Gala',
            'host_name' => 'Amara',
            'event_date' => Carbon::today()->toDateString(),
            'start_time' => '18:00',
            'venue' => 'City Hall',
            'total_seats' => 100,
            'total_tables' => 10,
        ]);
    }

    private function guest(Event $event, string $name = 'Chiamaka Balogun'): Guest
    {
        return Guest::create([
            'event_id' => $event->id,
            'name' => $name,
            'phone' => '+255 700 000 000',
            'table_number' => 6,
            'seat_number' => 1,
            'card_type' => 'double',
            'status' => 'sent',
        ]);
    }
}
