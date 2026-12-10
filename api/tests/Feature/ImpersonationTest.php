<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_impersonation_start_stop_and_blocked_writes_create_no_audit_rows(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();

        $auditCountBeforeStart = AuditLog::query()->count();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())
            ->assertOk()
            ->assertJsonPath('user.status', 'active');
        $this->assertSame($auditCountBeforeStart, AuditLog::query()->count());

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
        $this->assertSame($auditCountBeforeBlockedWrite, AuditLog::query()->count());

        $auditCountBeforeRead = AuditLog::query()->count();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->assertSame($auditCountBeforeRead, AuditLog::query()->count());

        $auditCountBeforeStop = AuditLog::query()->count();
        $this->deleteJson('/api/admin/impersonate')
            ->assertOk()
            ->assertJsonPath('user.status', 'active');
        $this->assertSame($auditCountBeforeStop, AuditLog::query()->count());
        $this->getJson('/api/user')->assertJsonPath('user.id', $admin->getKey());

        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'impersonation.%')->count());
    }

    public function test_logout_during_impersonation_restores_admin_instead_of_logging_out(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();
        $auditCountBeforeLogout = AuditLog::query()->count();

        $this->postJson('/logout')->assertNoContent();

        $this->assertSame($auditCountBeforeLogout, AuditLog::query()->count());
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $admin->getKey());
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'impersonation.%')->count());
    }

    public function test_admin_accounts_cannot_be_impersonated(): void
    {
        [$admin] = $this->createAdminAndUser();
        $adminTarget = User::factory()->create();
        $adminTarget->forceFill(['is_admin' => true])->save();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $auditCountBefore = AuditLog::query()->count();

        $this->postJson('/api/admin/impersonate/'.$adminTarget->getKey())->assertNotFound();

        $this->assertSame($auditCountBefore, AuditLog::query()->count());
    }

    public function test_closed_customer_cannot_be_impersonated(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $user->forceFill(['anonymized_at' => now()])->save();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $auditCount = AuditLog::query()->count();

        $this->postJson('/api/admin/impersonate/'.$user->getKey())
            ->assertForbidden()
            ->assertJsonPath('message', 'Closed users cannot be impersonated.');
        $this->getJson('/api/user')
            ->assertJsonPath('user.id', $admin->getKey())
            ->assertJsonPath('impersonating', null);

        $this->assertSame($auditCount, AuditLog::query()->count());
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
