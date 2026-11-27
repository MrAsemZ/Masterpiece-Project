<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImpersonationTest extends TestCase
{
    use RefreshDatabase;

    public function test_impersonation_is_read_only_and_each_request_is_logged(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();

        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();
        $this->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('user.id', $user->getKey())
            ->assertJsonPath('impersonating.read_only', true)
            ->assertJsonPath('impersonating.admin.id', $admin->getKey());

        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertForbidden();

        $this->assertDatabaseHas('audit_log', [
            'action' => 'impersonation.request',
            'user_id' => $user->getKey(),
            'acting_as_admin_id' => $admin->getKey(),
        ]);

        $this->deleteJson('/api/admin/impersonate')->assertOk();
        $this->getJson('/api/user')->assertJsonPath('user.id', $admin->getKey());
    }

    public function test_logout_during_impersonation_restores_admin_instead_of_logging_out(): void
    {
        [$admin, $user] = $this->createAdminAndUser();
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', ['email' => $admin->email, 'password' => 'password'])->assertSuccessful();
        $this->postJson('/api/admin/impersonate/'.$user->getKey())->assertOk();

        $this->postJson('/logout')->assertNoContent();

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
