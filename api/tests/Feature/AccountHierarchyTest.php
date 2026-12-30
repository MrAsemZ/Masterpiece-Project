<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class AccountHierarchyTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_expense_accounts_can_nest_move_to_root_and_keep_their_identity(): void
    {
        $this->seed(CategorySeeder::class);
        $user = User::factory()->create();
        $this->actingAs($user);

        $vehicles = $this->expense($user, 'Vehicle Expenses');
        $fuel = $this->expense($user, 'Fuel', $vehicles->id);
        $truck = $this->expense($user, 'Ford F-150 Fuel', $fuel->id);

        $chart = $this->getJson('/api/chart-of-accounts')->assertOk()->json('groups');
        $accounts = collect($chart)->firstWhere('type', 'expense')['accounts'];
        $this->assertSame([$vehicles->id, $fuel->id], [
            collect($accounts)->firstWhere('id', $fuel->id)['parent_account_id'],
            collect($accounts)->firstWhere('id', $truck->id)['parent_account_id'],
        ]);
        $this->patchJson("/api/accounts/{$vehicles->id}/parent", ['parent_account_id' => $truck->id])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_account_id');
        $this->patchJson("/api/accounts/{$fuel->id}/parent", ['parent_account_id' => $fuel->id])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_account_id');
        $this->patchJson("/api/accounts/{$fuel->id}/parent", ['parent_account_id' => null])->assertOk()
            ->assertJsonPath('account.parent_account_id', null)->assertJsonPath('account.code', $fuel->code);
        $this->assertSame($fuel->id, $truck->fresh()->parent_account_id);
        $this->assertSame($fuel->category_id, $fuel->fresh()->category_id);
    }

    public function test_parent_checks_ownership_type_and_active_status(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $foreign = $other->accounts()->create(['name' => 'Other checking', 'code' => '1000', 'type' => 'asset']);
        $this->actingAs($user);

        $equity = $this->postJson('/api/accounts', ['name' => 'Owner equity', 'type' => 'equity'])
            ->assertCreated()->assertJsonPath('account.can_import', false)->json('account.id');
        $this->postJson('/api/accounts', ['name' => 'Equity subaccount', 'type' => 'equity', 'parent_account_id' => $equity])
            ->assertCreated()->assertJsonPath('account.parent_account_id', $equity);

        $bank = $this->postJson('/api/accounts', ['name' => 'Operating bank', 'type' => 'asset'])->assertCreated()->json('account.id');
        $child = $this->postJson('/api/accounts', ['name' => 'Reserve bank', 'type' => 'asset', 'parent_account_id' => $bank])
            ->assertCreated()->assertJsonPath('account.parent_account_id', $bank)->json('account.id');

        foreach ([$foreign->id, $equity] as $invalid) {
            $this->patchJson("/api/accounts/$child/parent", ['parent_account_id' => $invalid])
                ->assertUnprocessable()->assertJsonValidationErrors('parent_account_id');
        }
        $this->patchJson("/api/accounts/$bank", ['is_active' => false])->assertConflict();
        $this->patchJson("/api/accounts/$child", ['is_active' => false])->assertOk()->assertJsonPath('account.is_active', false);
        $this->patchJson("/api/accounts/$bank", ['is_active' => false])->assertOk()->assertJsonPath('account.is_active', false);
        $this->postJson('/api/accounts', ['name' => 'Another bank', 'type' => 'asset', 'parent_account_id' => $bank])
            ->assertUnprocessable()->assertJsonValidationErrors('parent_account_id');
        $this->assertSame($bank, Account::findOrFail($child)->parent_account_id);

        $this->actingAs($other)->patchJson("/api/accounts/$child/parent", ['parent_account_id' => null])->assertNotFound();
        $this->actingAs($user)->patchJson("/api/accounts/$bank", ['is_active' => true])->assertOk()->assertJsonPath('account.is_active', true);
        $this->patchJson("/api/accounts/$child", ['is_active' => true])->assertOk()->assertJsonPath('account.is_active', true);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    private function expense(User $user, string $name, ?int $parentId = null): Account
    {
        $id = $this->postJson('/api/categories', ['name' => $name, 'kind' => 'expense', 'parent_account_id' => $parentId])
            ->assertCreated()->json('category.id');

        return $user->accounts()->where('category_id', $id)->sole();
    }
}
