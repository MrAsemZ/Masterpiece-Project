<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_gets_forbidden_from_admin_routes(): void
    {
        $user = User::factory()->create();
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');

        $this->getJson('/api/admin/overview')->assertForbidden();
    }

    public function test_admin_read_endpoints_do_not_create_audit_rows(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create(['name' => 'Target User', 'email' => 'target@example.test']);

        $this->actingAs($admin);
        $auditCountBefore = AuditLog::query()->count();

        $this->getJson('/api/admin/users?q=Target&plan=trial')->assertOk()->assertJsonPath('total', 1);
        $this->assertSame($auditCountBefore, AuditLog::query()->count());

        $this->getJson('/api/admin/users/'.$user->getKey())->assertOk();
        $this->assertSame($auditCountBefore, AuditLog::query()->count());

        $this->getJson('/api/admin/overview')->assertOk();
        $this->assertSame($auditCountBefore, AuditLog::query()->count());
    }

    public function test_suspend_writes_one_explicit_event_with_only_suspended_at(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)->postJson('/api/admin/users/'.$user->getKey().'/suspend')->assertOk();

        $this->assertSame($auditCountBefore + 1, AuditLog::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'model.updated')->where('subject_id', $user->getKey())->count());

        $event = AuditLog::query()->where('action', 'admin.user.suspended')->where('subject_id', $user->getKey())->firstOrFail();
        $this->assertSame(['suspended_at'], array_keys($event->before_values));
        $this->assertSame(['suspended_at'], array_keys($event->after_values));
    }

    public function test_unsuspend_writes_only_its_explicit_event(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)->postJson('/api/admin/users/'.$user->getKey().'/unsuspend')->assertOk();

        $this->assertSame($auditCountBefore + 1, AuditLog::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.user.unsuspended')->where('subject_id', $user->getKey())->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'model.updated')->where('subject_id', $user->getKey())->count());
    }
}
