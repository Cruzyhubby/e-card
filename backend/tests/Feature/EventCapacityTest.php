<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventCapacityTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_can_be_created_without_a_seat_plan(): void
    {
        $organizer = $this->organizer();

        $response = $this->withHeaders($this->auth($organizer))->postJson('/api/events', [
            'title' => 'Community Seminar',
            'category' => 'seminar',
            'host_name' => 'Fahari Team',
            'event_date' => '2027-02-14',
            'start_time' => '10:00',
            'venue' => 'Dar es Salaam',
        ]);

        $response->assertCreated()
            ->assertJsonPath('total_seats', 0)
            ->assertJsonPath('total_tables', 0);

        $event = Event::query()->where('title', 'Community Seminar')->firstOrFail();
        $this->assertSame(0, (int) $event->total_seats);
        $this->assertSame(0, (int) $event->total_tables);
    }

    public function test_balanced_capacity_can_be_cleared_on_update(): void
    {
        $organizer = $this->organizer();
        $event = Event::create([
            'user_id' => $organizer->id,
            'title' => 'Gala Night',
            'category' => 'gala',
            'host_name' => 'Fahari Team',
            'event_date' => '2027-03-20',
            'start_time' => '18:00',
            'venue' => 'City Hall',
            'total_seats' => 220,
            'total_tables' => 22,
        ]);

        $response = $this->withHeaders($this->auth($organizer))
            ->patchJson("/api/events/{$event->id}", [
                'total_seats' => null,
                'total_tables' => null,
            ]);

        $response->assertOk()
            ->assertJsonPath('total_seats', 0)
            ->assertJsonPath('total_tables', 0);
    }

    public function test_seats_still_reject_zero_when_provided(): void
    {
        $organizer = $this->organizer();

        $this->withHeaders($this->auth($organizer))
            ->postJson('/api/events', [
                'title' => 'Zero Seats',
                'category' => 'seminar',
                'host_name' => 'Fahari Team',
                'event_date' => '2027-04-01',
                'start_time' => '09:00',
                'venue' => 'Arusha',
                'total_seats' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('total_seats');
    }

    private function organizer(): User
    {
        return User::create([
            'name' => 'Amara Okafor',
            'email' => 'capacity@example.com',
            'password' => 'secret1234',
            'role' => 'organizer',
            'status' => 'active',
            'must_change_password' => false,
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function auth(User $user): array
    {
        return ['Authorization' => 'Bearer '.$user->createToken('test')->plainTextToken];
    }
}