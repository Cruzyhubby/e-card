<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventUsherAssignment;
use App\Models\Guest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EventLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_follows_the_event_date_and_ended_at(): void
    {
        $organizer = $this->organizer();

        $draft = $this->event($organizer, Carbon::today()->addDays(3)->toDateString());
        $live = $this->event($organizer, Carbon::today()->toDateString());
        $ended = $this->event($organizer, Carbon::today()->toDateString(), Carbon::now());

        $this->assertSame('draft', $draft->phase);
        $this->assertSame('live', $live->phase);
        $this->assertSame('ended', $ended->phase);
    }

    public function test_an_event_can_only_be_ended_once_its_date_arrives(): void
    {
        $organizer = $this->organizer();
        $upcoming = $this->event($organizer, Carbon::today()->addDay()->toDateString());

        Sanctum::actingAs($organizer);

        $this->postJson('/api/events/'.$upcoming->id.'/end')
            ->assertStatus(422)
            ->assertJsonValidationErrors('event');

        $this->assertNull($upcoming->refresh()->ended_at);
    }

    public function test_ending_a_live_event_releases_its_usher_accounts(): void
    {
        $organizer = $this->organizer();
        $event = $this->event($organizer, Carbon::today()->toDateString());
        $usher = $this->usher($organizer, $event, 'Main Gate');
        $usher->createToken('gate');

        Sanctum::actingAs($organizer);

        $this->postJson('/api/events/'.$event->id.'/end')
            ->assertOk()
            ->assertJsonPath('event.phase', 'ended');

        $this->assertNotNull($event->refresh()->ended_at);
        $this->assertSame(0, EventUsherAssignment::query()
            ->where('event_id', $event->id)
            ->where('status', 'active')
            ->count());
        $this->assertNull($usher->refresh()->event_id);
        $this->assertSame(0, $usher->tokens()->count());

        $this->postJson('/api/auth/login', [
            'login' => 'main gate',
            'password' => 'secret1234',
        ])
            ->assertStatus(403)
            ->assertJsonPath('message', 'This usher account is not linked to an event. Contact your organizer.');
    }

    public function test_scanning_is_denied_before_the_event_starts_and_after_it_ends(): void
    {
        $organizer = $this->organizer();
        $draft = $this->event($organizer, Carbon::today()->addDay()->toDateString());
        $guest = $this->guest($draft);

        Sanctum::actingAs($organizer);

        $this->postJson('/api/check-in/verify', ['token' => $guest->qr_token])
            ->assertOk()
            ->assertJsonPath('status', 'DENIED')
            ->assertJsonPath('message', 'This event has not started yet.');

        $draft->update(['event_date' => Carbon::today()->toDateString()]);

        $this->postJson('/api/events/'.$draft->id.'/end')->assertOk();

        $this->postJson('/api/check-in/verify', ['token' => $guest->qr_token])
            ->assertOk()
            ->assertJsonPath('status', 'DENIED')
            ->assertJsonPath('message', 'This event has ended.');

        $this->assertSame('sent', $guest->refresh()->status);
    }

    public function test_the_available_list_excludes_accounts_busy_on_another_event(): void
    {
        $organizer = $this->organizer();
        $live = $this->event($organizer, Carbon::today()->toDateString());
        $upcoming = $this->event($organizer, Carbon::today()->addWeek()->toDateString());
        $busy = $this->usher($organizer, $live, 'Gate One');
        $free = $this->usher($organizer, $live, 'Gate Two');

        EventUsherAssignment::query()->where('user_id', $free->id)->update(['status' => 'ended', 'ended_at' => now()]);
        $free->forceFill(['event_id' => null])->save();

        Sanctum::actingAs($organizer);

        $this->getJson('/api/events/'.$upcoming->id.'/ushers/available')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $free->id)
            ->assertJsonPath('data.0.device_label', 'Gate Two');

        $this->postJson('/api/events/'.$upcoming->id.'/ushers/assign', ['usher_id' => $busy->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('usher_id');
    }

    public function test_a_released_account_keeps_its_password_when_reassigned(): void
    {
        $organizer = $this->organizer();
        $live = $this->event($organizer, Carbon::today()->toDateString());
        $upcoming = $this->event($organizer, Carbon::today()->addWeek()->toDateString());
        $usher = $this->usher($organizer, $live, 'Main Gate');

        Sanctum::actingAs($organizer);
        $this->postJson('/api/events/'.$live->id.'/end')->assertOk();

        $this->postJson('/api/events/'.$upcoming->id.'/ushers/assign', [
            'usher_id' => $usher->id,
            'calling_enabled' => false,
        ])
            ->assertOk()
            ->assertJsonPath('credentials', null)
            ->assertJsonPath('usher.event_id', $upcoming->id);

        $this->assertSame($upcoming->id, (int) $usher->refresh()->event_id);

        $this->postJson('/api/auth/login', [
            'login' => 'main gate',
            'password' => 'secret1234',
        ])->assertOk();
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

    private function event(User $organizer, string $date, ?Carbon $endedAt = null): Event
    {
        return Event::create([
            'user_id' => $organizer->id,
            'title' => 'Gala Night',
            'category' => 'Gala',
            'host_name' => 'Amara',
            'event_date' => $date,
            'start_time' => '18:00',
            'venue' => 'City Hall',
            'total_seats' => 100,
            'total_tables' => 10,
            'ended_at' => $endedAt,
        ]);
    }

    private function usher(User $organizer, Event $event, string $label): User
    {
        $usher = User::create([
            'name' => $label,
            'email' => null,
            'password' => 'secret1234',
            'role' => 'usher',
            'status' => 'active',
            'device_label' => $label,
            'event_id' => $event->id,
            'must_change_password' => false,
        ]);

        EventUsherAssignment::create([
            'event_id' => $event->id,
            'user_id' => $usher->id,
            'status' => 'active',
            'assigned_at' => now(),
            'assigned_by' => $organizer->id,
        ]);

        return $usher;
    }

    private function guest(Event $event): Guest
    {
        return Guest::create([
            'event_id' => $event->id,
            'name' => 'Adaeze Nwosu',
            'status' => 'sent',
            'card_type' => 'vip',
        ]);
    }
}