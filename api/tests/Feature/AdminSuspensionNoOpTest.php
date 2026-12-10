<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSuspensionNoOpTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_status_changes_leave_customer_and_audit_log_unchanged(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $active = User::factory()->create();
        $suspended = User::factory()->create(['suspended_at' => now()->subDay()]);
        $auditCount = AuditLog::query()->count();
        $activeBefore = $active->fresh()->getRawOriginal();
        $suspendedBefore = $suspended->fresh()->getRawOriginal();

        $this->actingAs($admin)->postJson('/api/admin/users/'.$active->getKey().'/unsuspend')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account is not suspended.');
        $this->postJson('/api/admin/users/'.$suspended->getKey().'/suspend')
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This account is already suspended.');

        $this->assertSame($activeBefore, $active->fresh()->getRawOriginal());
        $this->assertSame($suspendedBefore, $suspended->fresh()->getRawOriginal());
        $this->assertSame($auditCount, AuditLog::query()->count());
    }
}
