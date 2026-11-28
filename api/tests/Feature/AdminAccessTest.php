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

    public function test_admin_users_and_overview_counts_exclude_admin_accounts(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $adminTarget = User::factory()->create();
        $adminTarget->forceFill([
            'is_admin' => true,
            'stripe_id' => 'cus_admin',
            'suspended_at' => now(),
        ])->save();

        $customers = collect([
            User::factory()->create(),
            User::factory()->create(['stripe_id' => 'cus_customer']),
            User::factory()->create(['suspended_at' => now()]),
            User::factory()->create(['anonymized_at' => now()]),
        ]);

        $this->actingAs($admin);

        $usersResponse = $this->getJson('/api/admin/users')->assertOk()->assertJsonPath('total', 4);
        $userIds = collect($usersResponse->json('data'))->pluck('id');
        $this->assertNotContains($admin->getKey(), $userIds);
        $this->assertNotContains($adminTarget->getKey(), $userIds);

        $overviewResponse = $this->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('users', 4)
            ->assertJsonPath('paying_users', 1)
            ->assertJsonPath('suspended_users', 1);

        $latestSignups = collect($overviewResponse->json('latest_signups'));
        $this->assertSame(4, $latestSignups->count());
        $this->assertNotContains($admin->getKey(), $latestSignups->pluck('id'));
        $this->assertNotContains($adminTarget->getKey(), $latestSignups->pluck('id'));
        $this->assertSame(
            $customers->count(),
            $latestSignups->whereIn('id', $customers->pluck('id'))->count(),
        );
        $this->assertContains('status', array_keys($latestSignups->first()));
        $latestById = $latestSignups->keyBy('id');
        $this->assertSame('active', $latestById[$customers[0]->getKey()]['status']);
        $this->assertSame('active', $latestById[$customers[1]->getKey()]['status']);
        $this->assertSame('suspended', $latestById[$customers[2]->getKey()]['status']);
        $this->assertSame('closed', $latestById[$customers[3]->getKey()]['status']);
    }

    public function test_admin_user_status_is_computed_and_filter_is_validated_and_server_side(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $active = User::factory()->create();
        $suspended = User::factory()->create(['suspended_at' => now()]);
        $closed = User::factory()->create(['anonymized_at' => now(), 'suspended_at' => now()]);
        $this->actingAs($admin);

        $allUsers = collect($this->getJson('/api/admin/users')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame('active', $allUsers[$active->getKey()]['status']);
        $this->assertSame('suspended', $allUsers[$suspended->getKey()]['status']);
        $this->assertSame('closed', $allUsers[$closed->getKey()]['status']);

        $this->getJson('/api/admin/users/'.$closed->getKey())
            ->assertOk()
            ->assertJsonPath('user.status', 'closed');
        $this->getJson('/api/admin/audit-log?user_id='.$closed->getKey())
            ->assertOk()
            ->assertJsonPath('data.0.user.status', 'closed');

        foreach ([
            'active' => $active,
            'suspended' => $suspended,
            'closed' => $closed,
        ] as $status => $user) {
            $this->getJson('/api/admin/users?status='.$status)
                ->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('data.0.id', $user->getKey())
                ->assertJsonPath('data.0.status', $status);
        }

        $this->getJson('/api/admin/users?status=unknown')->assertUnprocessable();
    }

    public function test_admin_account_targets_return_not_found_for_show_suspend_and_unsuspend(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $adminTarget = User::factory()->create();
        $adminTarget->forceFill(['is_admin' => true])->save();
        $this->actingAs($admin);

        $this->getJson('/api/admin/users/'.$adminTarget->getKey())->assertNotFound();
        $this->postJson('/api/admin/users/'.$adminTarget->getKey().'/suspend')->assertNotFound();
        $this->postJson('/api/admin/users/'.$adminTarget->getKey().'/unsuspend')->assertNotFound();
    }

    public function test_suspend_writes_one_explicit_event_with_only_suspended_at(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)
            ->postJson('/api/admin/users/'.$user->getKey().'/suspend')
            ->assertOk()
            ->assertJsonPath('user.status', 'suspended');

        $this->assertSame($auditCountBefore + 1, AuditLog::query()->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'model.updated')->where('subject_id', $user->getKey())->count());

        $event = AuditLog::query()->where('action', 'admin.user.suspended')->where('subject_id', $user->getKey())->firstOrFail();
        $this->assertSame(['suspended_at'], array_keys($event->before_values));
        $this->assertSame(['suspended_at'], array_keys($event->after_values));
    }

    public function test_admin_targets_cannot_be_suspended_or_unsuspended(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $adminTarget = User::factory()->create();
        $adminTarget->forceFill(['is_admin' => true, 'suspended_at' => now()])->save();
        $suspendedAt = $adminTarget->suspended_at->toISOString();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)
            ->postJson('/api/admin/users/'.$adminTarget->getKey().'/suspend')
            ->assertNotFound();
        $this->assertNotNull($adminTarget->fresh()->suspended_at);
        $this->assertSame($auditCountBefore, AuditLog::query()->count());

        $this->postJson('/api/admin/users/'.$adminTarget->getKey().'/unsuspend')
            ->assertNotFound();
        $this->assertSame($suspendedAt, $adminTarget->fresh()->suspended_at->toISOString());
        $this->assertSame($auditCountBefore, AuditLog::query()->count());
    }

    public function test_admin_cannot_suspend_themselves(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)
            ->postJson('/api/admin/users/'.$admin->getKey().'/suspend')
            ->assertNotFound();

        $this->assertNull($admin->fresh()->suspended_at);
        $this->assertSame($auditCountBefore, AuditLog::query()->count());
    }

    public function test_unsuspend_writes_only_its_explicit_event(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_admin' => true])->save();
        $user = User::factory()->create();
        $user->forceFill(['suspended_at' => now()])->save();
        $auditCountBefore = AuditLog::query()->count();

        $this->actingAs($admin)
            ->postJson('/api/admin/users/'.$user->getKey().'/unsuspend')
            ->assertOk()
            ->assertJsonPath('user.status', 'active');

        $this->assertSame($auditCountBefore + 1, AuditLog::query()->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'admin.user.unsuspended')->where('subject_id', $user->getKey())->count());
        $this->assertSame(0, AuditLog::query()->where('action', 'model.updated')->where('subject_id', $user->getKey())->count());
    }
}
