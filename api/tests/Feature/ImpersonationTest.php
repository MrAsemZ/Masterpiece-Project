<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_impersonation_logs_start_stop_and_blocked_writes_but_not_reads(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();

        $auditCountBeforeStart = AuditLog::query()->count();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();
        $this->assertSame($auditCountBeforeStart + 1, AuditLog::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'impersonation.started')->count());

        $auditCountBeforeBootstrap = AuditLog::query()->count();
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.id', $user->getKey())
            ->assertJsonPath('impersonating.read_only', true)
            ->assertJsonPath('impersonating.admin.id', $admin->getKey());
        $this->assertSame($auditCountBeforeBootstrap, AuditLog::query()->count());
        $this->getJson('/sanctum/csrf-cookie');
        $this->assertSame($auditCountBeforeBootstrap, AuditLog::query()->count());

        $auditCountBeforeBlockedWrite = AuditLog::query()->count();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertForbidden();
        $this->assertSame($auditCountBeforeBlockedWrite + 1, AuditLog::query()->count());
        $blockedWrite = AuditLog::query()->where('action', 'impersonation.write_blocked')->latest('id')->firstOrFail();
        $this->assertSame('POST', $blockedWrite->after_values['method']);
        $this->assertSame('api/admin/impersonate/'.$user->getKey(), $blockedWrite->after_values['path']);

        $auditCountBeforeRead = AuditLog::query()->count();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->assertSame($auditCountBeforeRead, AuditLog::query()->count());

        $auditCountBeforeStop = AuditLog::query()->count();
        $this->deleteJson('/api/admin/impersonate')->assertOk();
        $this->assertSame($auditCountBeforeStop + 1, AuditLog::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'impersonation.stopped')->count());
        $this->getJson('/api/user')->assertJsonPath('user.id', $admin->getKey());
    }

    public function test_logout_during_impersonation_restores_admin_instead_of_logging_out(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();
        $auditCountBeforeLogout = AuditLog::query()->count();

        $this->postJson('/logout')->assertNoContent();

        $this->assertSame($auditCountBeforeLogout + 1, AuditLog::query()->count());
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $admin->getKey());
        $this->assertDatabaseHas('audit_log', [
            'action' => 'impersonation.stopped',
            'acting_as_admin_id' => $admin->getKey(),
        ]);
    }

    /** @return array{User, User} */
    private function createAdminAndUser(): array
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create();

        return [$admin, $user];
    }
}
