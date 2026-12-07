<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LogoutAllTest extends TestCase
{
    use RefreshDatabase;

    public function test_logout_all_revokes_every_token_and_is_audited(): void
    {
        $user = User::create([
            'name' => 'Amara Okafor',
            'email' => 'amara@example.com',
            'password' => 'secret1234',
            'role' => 'organizer',
            'status' => 'active',
            'must_change_password' => false,
        ]);

        $user->createToken('console-a');
        $user->createToken('console-b');

        Sanctum::actingAs($user);

        $this->postJson('/api/auth/logout-all')->assertNoContent();

        $this->assertSame(0, $user->tokens()->count());
        $this->assertTrue(
            AuditLog::query()
                ->where('action', 'auth.logout_all')
                ->where('actor_id', $user->id)
                ->exists()
        );
    }
}
