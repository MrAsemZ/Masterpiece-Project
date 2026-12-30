<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\CustomCategoryCreator;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class CustomerFollowupApiTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    public function test_merchant_rules_override_keywords_only_for_the_owner_on_later_imports(): void
    {
        $this->seed(CategorySeeder::class);
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $travel = Category::where('name', 'Travel')->firstOrFail();
        $private = app(CustomCategoryCreator::class)->create($other, 'Private category', 'expense');
        $count = AuditLog::count();

        $this->actingAs($customer)->postJson('/api/rules', ['merchant' => 'Starbucks', 'category_id' => $private->id])->assertNotFound();
        $this->postJson('/api/rules', ['merchant' => 'Starbucks', 'category_id' => $travel->id])->assertCreated()
            ->assertJsonPath('rule.merchant', 'Starbucks')->assertJsonPath('rule.category_id', $travel->id);
        $this->postJson('/api/rules', ['merchant' => 'STARBUCKS', 'category_id' => $travel->id])->assertConflict();
        $this->assertSame($count + 1, AuditLog::count());

        $this->import($customer);
        $this->getJson('/api/review-queue')->assertOk()
            ->assertJsonPath('data.0.transaction.category_id', null)
            ->assertJsonPath('data.0.suggestion.category.name', 'Travel')
            ->assertJsonPath('data.0.suggestion.confidence', 100)
            ->assertJsonPath('data.0.suggestion.reason', 'Matched your merchant rule.');
        $this->import($other);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('data.0.suggestion.category.name', 'Meals');
        $this->assertSame(1, $customer->rules()->count());
        $this->assertSame(0, $other->rules()->count());
    }

    public function test_tax_payments_belong_to_the_customer_and_selected_year(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $other->taxPayments()->create(['tax_year' => 2026, 'paid_on' => '2026-09-15', 'amount_cents' => 10000]);
        $count = AuditLog::count();

        $this->actingAs($customer)->postJson('/api/tax-payments', ['tax_year' => 2026, 'paid_on' => '2026-10-15', 'amount_cents' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $id = $this->postJson('/api/tax-payments', ['tax_year' => 2026, 'paid_on' => '2026-10-15', 'amount_cents' => 12345])
            ->assertCreated()->assertJsonPath('payment.amount_cents', 12345)->json('payment.id');
        $payment = ['id' => $id, 'tax_year' => 2026, 'paid_on' => '2026-10-15', 'amount_cents' => 12345];
        $this->getJson('/api/tax-payments?year=2026')->assertOk()->assertExactJson(['data' => [$payment]]);
        $this->getJson('/api/tax-payments?year=2025')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/api/tax-estimate?year=2026')->assertOk()
            ->assertJsonCount(1, 'payments')->assertJsonPath('payments.0.id', $id)
            ->assertJsonPath('payments.0.amount_cents', $payment['amount_cents']);
        $this->assertSame($count + 1, AuditLog::count());
    }

    public function test_chart_and_profile_return_only_the_customers_data(): void
    {
        $customer = User::factory()->create(['is_admin' => false]);
        $other = User::factory()->create();
        $account = $customer->accounts()->create(['code' => '1000', 'name' => 'My bank', 'type' => 'asset', 'is_system' => false, 'is_active' => true]);
        $other->accounts()->create(['code' => '1000', 'name' => 'Private bank', 'type' => 'asset']);
        $count = AuditLog::count();

        $this->actingAs($customer)->getJson('/api/chart-of-accounts?year=2026')->assertOk()
            ->assertJsonPath('period.to', '2026-12-31')
            ->assertJsonPath('account_count', 1)
            ->assertJsonPath('groups.0.accounts.0.id', $account->id)
            ->assertJsonPath('groups.0.accounts.0.balance_cents', 0)
            ->assertJsonMissing(['name' => 'Private bank']);
        $this->patchJson('/api/profile', ['name' => 'Maya Chen', 'business_name' => 'Chen Studio', 'is_admin' => true])
            ->assertOk()->assertContent('');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.name', 'Maya Chen')
            ->assertJsonPath('user.business_name', 'Chen Studio')->assertJsonPath('user.is_admin', false);
        $this->patchJson('/api/profile', ['name' => 'Maya Chen', 'business_name' => 'Chen Studio'])->assertOk();
        $this->assertSame($count + 1, AuditLog::count());
    }

    public function test_assistant_saves_a_stub_exchange_only_after_an_approval(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();
        $other->chatMessages()->create(['role' => 'user', 'content' => 'Private question']);
        $this->actingAs($customer)->getJson('/api/assistant/messages')->assertOk()
            ->assertJsonPath('available', false)->assertJsonPath('total', 0);
        $this->postJson('/api/assistant/messages', ['question' => 'What can I review?'])->assertConflict();
        $account = $customer->accounts()->create(['code' => '1000', 'name' => 'Bank', 'type' => 'asset']);
        $customer->transactions()->create([
            'account_id' => $account->id, 'transacted_at' => '2026-11-20', 'description' => 'Fixture',
            'amount_cents' => 10000, 'fingerprint' => str_repeat('0', 64), 'status' => 'approved',
        ]);
        $count = AuditLog::count();

        $this->postJson('/api/assistant/messages', ['question' => 'What can I review?'])->assertCreated()
            ->assertJsonCount(2, 'messages')
            ->assertJsonPath('messages.0.role', 'user')
            ->assertJsonPath('messages.1.role', 'assistant')
            ->assertJsonPath('messages.1.source', null)
            ->assertJsonPath('messages.1.content', 'The assistant is in demo mode. Review approved transactions and their categories in Transactions.');
        $this->getJson('/api/assistant/messages?per_page=1')->assertOk()
            ->assertJsonPath('available', true)->assertJsonPath('total', 2)->assertJsonPath('last_page', 2)
            ->assertJsonPath('data.0.role', 'assistant')->assertJsonMissing(['content' => 'Private question']);
        $this->assertSame($count + 2, AuditLog::count());
    }

    private function import(User $user): void
    {
        $account = $user->accounts()->create(['code' => '1000', 'name' => 'Bank', 'type' => 'asset']);
        $this->actingAs($user)->post('/api/imports', [
            'account_id' => $account->id,
            'file' => UploadedFile::fake()->createWithContent('card.csv', "date,description,merchant,amount\n2026-11-20,Coffee,STARBUCKS,-10\n"),
        ], ['Accept' => 'application/json'])->assertAccepted();
    }
}
