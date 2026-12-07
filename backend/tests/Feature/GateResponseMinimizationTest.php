<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GateResponseMinimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_usher_verify_returns_no_contact_details_or_qr_credential(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $guest = $this->guest($event);
        $usher = $this->usher($event);

        Sanctum::actingAs($usher);

        $this->postJson('/api/check-in/verify', ['token' => $guest->invitation_url])
            ->assertOk()
            ->assertJsonPath('status', 'VALID')
            ->assertJsonPath('guest.name', 'Chiamaka Balogun')
            ->assertJsonPath('guest.ticket_number', $guest->ticket_number)
            ->assertJsonMissingPath('guest.phone')
            ->assertJsonMissingPath('guest.email')
            ->assertJsonMissingPath('guest.notes')
            ->assertJsonMissingPath('guest.qr_token')
            ->assertJsonMissingPath('guest.invitation_url');
    }

    public function test_event_owner_still_receives_the_full_guest_record(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $guest = $this->guest($event);

        Sanctum::actingAs($organizer);

        $this->postJson('/api/check-in/verify', ['token' => $guest->invitation_url])
            ->assertOk()
            ->assertJsonPath('status', 'VALID')
            ->assertJsonPath('guest.phone', '+255 700 000 000')
            ->assertJsonPath('guest.email', 'guest@example.com');
    }

    public function test_usher_cannot_read_the_guest_directory(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer);
        $this->guest($event);
        $usher = $this->usher($event);

        Sanctum::actingAs($usher);

        $this->getJson('/api/events/'.$event->id.'/guests')->assertForbidden();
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

    private function usher(Event $event): User
    {
        return User::create([
            'name' => 'Main Gate',
            'email' => 'gate.one@example.com',
            'password' => 'secret1234',
            'role' => 'usher',
            'status' => 'active',
            'device_label' => 'Main Gate',
            'event_id' => $event->id,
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

    private function guest(Event $event): Guest
    {
        return Guest::create([
            'event_id' => $event->id,
            'name' => 'Chiamaka Balogun',
            'phone' => '+255 700 000 000',
            'email' => 'guest@example.com',
            'table_number' => 6,
            'seat_number' => 1,
            'card_type' => 'double',
            'status' => 'sent',
        ]);
    }
}
