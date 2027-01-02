<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_cannot_start_impersonation_for_any_target(): void
    {
        config(['app.debug' => false]);
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $before = AuditLog::count();
        foreach ([$user->getKey(), $admin->getKey(), PHP_INT_MAX] as $target) {
            $this->postJson('/api/admin/impersonate/'.$target)->assertForbidden()
                ->assertExactJson(['message' => 'Customer impersonation is paused.'])
                ->assertSessionMissing('admin_impersonator_id');
        }
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $admin->getKey())->assertJsonPath('impersonating', null);
        $this->assertSame($before, AuditLog::count());
    }

    public function test_legacy_session_exposes_only_a_preview_marker_and_can_return_to_admin(): void
    {
        config(['app.debug' => false]);
        [$admin, $user] = $this->createAdminAndUser();
        $this->withLegacySession($admin, $user);
        $before = AuditLog::count();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('impersonating.read_only', true)
            ->assertJsonPath('user.id', 0)->assertJsonPath('user.email', '')
            ->assertJsonPath('user.business_name', '')->assertJsonMissing(['name' => $user->name]);
        $protected = ['dashboard', 'chart-of-accounts', 'accounts', 'transactions', 'tax-estimate?year=2026&scenario=single_business_2026',
            'review-queue', 'billing', 'admin/users'];
        foreach ($protected as $path) {
            $this->getJson('/api/'.$path)->assertForbidden()->assertExactJson(['message' => 'Customer impersonation is paused.']);
        }
        $this->postJson('/api/categories', ['name' => 'Blocked', 'kind' => 'expense'])->assertForbidden();
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent();
        $this->deleteJson('/api/admin/impersonate')->assertOk()->assertJsonPath('user.id', $admin->getKey());
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $admin->getKey())->assertJsonPath('impersonating', null);
        $this->assertSame($before, AuditLog::count());
    }

    public function test_logout_during_a_legacy_session_restores_the_admin(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withLegacySession($admin, $user);
        $before = AuditLog::count();
        $this->postJson('/logout')->assertNoContent();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $admin->getKey());
        $this->assertSame($before, AuditLog::count());
    }

    public function test_a_legacy_session_can_exit_when_the_customer_is_closed(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $user->forceFill(['anonymized_at' => now()])->save();
        $this->withLegacySession($admin, $user);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.email', '');
        $this->deleteJson('/api/admin/impersonate')->assertOk()->assertJsonPath('user.id', $admin->getKey());
    }

    private function withLegacySession(User $admin, User $user): void
    {
        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web')
            ->withSession(['admin_impersonator_id' => $admin->getKey()]);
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
