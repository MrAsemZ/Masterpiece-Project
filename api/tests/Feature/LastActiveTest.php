<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LastActiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_is_throttled_and_does_not_write_audit_rows(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $auditCount = AuditLog::query()->count();
        $originalUpdatedAt = $user->updated_at;

        $this->getJson('/api/user')->assertUnauthorized();
        $this->assertNull($user->fresh()->last_active_at);

        $this->actingAs($user)->getJson('/api/user')->assertOk();
        $firstActive = $user->fresh()->last_active_at;
        $this->assertEquals(now(), $firstActive);

        $this->travel(4)->minutes();
        $this->getJson('/api/user')->assertOk();
        $this->assertEquals($firstActive, $user->fresh()->last_active_at);

        $this->travel(1)->minute();
        $this->getJson('/api/user')->assertOk();
        $this->assertEquals($firstActive, $user->fresh()->last_active_at);

        $this->travel(1)->second();
        $this->getJson('/api/user')->assertOk();
        $this->assertEquals(now(), $user->fresh()->last_active_at);
        $this->assertEquals($originalUpdatedAt, $user->fresh()->updated_at);
        $this->assertSame($auditCount, AuditLog::query()->count());
    }

    public function test_admin_responses_expose_nullable_iso_last_activity(): void
    {
        $this->freezeSecond();
        $user = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->getJson('/api/admin/users')
            ->assertOk()->assertJsonPath('data.0.last_active_at', null);
        $this->getJson('/api/admin/users/'.$user->getKey())
            ->assertOk()->assertJsonPath('user.last_active_at', null);

        $this->actingAs($user)->getJson('/api/user')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/users')
            ->assertOk()->assertJsonPath('data.0.last_active_at', now()->toISOString());
        $this->getJson('/api/admin/users/'.$user->getKey())
            ->assertOk()->assertJsonPath('user.last_active_at', now()->toISOString());
    }

    public function test_viewing_as_customer_does_not_update_last_activity(): void
    {
        $this->freezeSecond();
        $admin = User::factory()->create(['is_admin' => true]);
        $user = User::factory()->create(['last_active_at' => now()->subHour()]);
        $lastActive = $user->last_active_at;
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $auditCount = AuditLog::query()->count();

        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $user->getKey());
        $this->deleteJson('/api/admin/impersonate')->assertOk();

        $this->assertEquals($lastActive, $user->fresh()->last_active_at);
        $this->assertSame($auditCount, AuditLog::query()->count());
    }
}
