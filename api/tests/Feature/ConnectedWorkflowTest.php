<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\PlaidConnection;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class ConnectedWorkflowTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    private function customer(): User
    {
        $this->seed(CategorySeeder::class);
        $password = Str::random(32);
        $user = app(CreateNewUser::class)->create([
            'name' => 'Owner', 'business_name' => 'Testing', 'email' => 'owner@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ]);
        $this->actingAs($user);

        return $user;
    }

    private function upload(int $account): int
    {
        return $this->post('/api/imports', [
            'account_id' => $account,
            'file' => UploadedFile::fake()->createWithContent('test.csv',
                "date,description,amount\n2026-01-10,GitHub,-100\n2026-01-11,Cafe,-9\n"),
        ], ['Accept' => 'application/json'])->assertAccepted()->json('batch.id');
    }

    public function test_generated_codes_and_diagnostics_preserve_existing_accounts(): void
    {
        $user = $this->customer();
        $bank = $this->postJson('/api/accounts', ['name' => 'Test bank', 'type' => 'asset'])
            ->assertCreated()->json('account');
        $this->patchJson('/api/accounts/'.$bank['id'], ['is_active' => false])->assertOk();
        $next = $this->postJson('/api/accounts', ['name' => 'Next bank', 'type' => 'asset'])
            ->assertCreated()->json('account');
        $this->assertNotSame($bank['code'], $next['code']);
        $this->postJson('/api/accounts', ['name' => 'Card', 'type' => 'liability'])
            ->assertCreated()->assertJsonPath('account.code', '2100');

        $this->upload($next['id']);
        $this->getJson('/api/review-queue?from=2026-01-10&to=2026-01-10')->assertOk()->assertJsonPath('counts.pending', 1);
        $this->getJson('/api/transactions?q=GitHub')->assertOk()
            ->assertJsonPath('data.0.suggestion.confidence', 90)->assertJsonPath('data.0.category', null);
        $user->transactions()->firstOrFail()->update(['status' => 'approved']);
        $this->getJson('/api/book-status?scope=all')->assertOk()->assertJsonPath('missing', 1);
        $this->getJson('/api/transactions?posting=missing')->assertOk()->assertJsonPath('total', 1);
        $this->actingAs(User::factory()->create())->getJson('/api/book-status?scope=all')->assertOk()->assertJsonPath('missing', 0);
    }

    public function test_journal_references_match_history_without_disclosing_another_customers_data(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 19));
        $user = $this->customer();
        $this->upload($user->accounts()->importable()->firstOrFail()->id);
        $row = $user->transactions()->firstOrFail();
        $row->update(['status' => 'approved', 'bank_feed_state' => 'removed']);
        $other = User::factory()->create();
        $entry = $other->journalEntries()->create([
            'transaction_id' => $row->id, 'posted_at' => $row->transacted_at, 'description' => 'Private',
        ]);
        $before = AuditLog::count();

        $this->getJson('/api/book-status?scope=year')->assertOk()->assertJsonPath('missing', 1)
            ->assertJsonMissingPath('data');
        $this->getJson('/api/book-status?scope=year&issue=missing')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0', [
                'type' => 'transaction', 'id' => $row->id, 'date' => $row->transacted_at->toDateString(),
                'source' => 'import', 'removed' => true, 'category_selected' => false,
            ]);
        $this->getJson('/api/transactions?posting=missing')->assertOk()
            ->assertJsonPath('data.0.id', $row->id)->assertJsonPath('data.0.removed', true);
        $this->getJson('/api/transactions')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonMissing(['id' => $row->id, 'status' => 'approved']);
        $this->getJson('/api/book-status?scope=year&issue=unknown')->assertUnprocessable();
        $this->getJson('/api/book-status?scope=year&issue=missing&page=0')->assertUnprocessable();

        $this->actingAs($other)->getJson('/api/book-status?scope=all&issue=missing')->assertOk()
            ->assertJsonPath('data', []);
        $this->getJson('/api/book-status?scope=all&issue=unmatched')->assertOk()
            ->assertJsonPath('data.0', [
                'type' => 'entry', 'id' => $entry->id, 'date' => $row->transacted_at->toDateString(),
            ]);
        $this->assertSame($before, AuditLog::count());
    }

    public function test_billing_history_is_local_even_without_webhook_configuration(): void
    {
        config(['rasin.stripe.webhook_secret' => null]);
        $this->actingAs(User::factory()->create())->getJson('/api/billing')
            ->assertOk()->assertJsonPath('subscription', null)->assertJsonPath('billing_configured', false)
            ->assertJsonPath('invoices.total', 0);
    }

    public function test_review_requires_the_confirmed_version_even_after_another_tab_saves(): void
    {
        $user = $this->customer();
        $batch = $this->upload($user->accounts()->where('code', '1000')->sole()->id);
        $this->assertNull($user->importBatches()->findOrFail($batch)->errors);
        $rows = $this->getJson('/api/review-queue')->assertOk()->json('data');
        $expected = [];
        foreach ($rows as $row) {
            $expected[$row['transaction']['id']] = [
                'revision' => $row['revision'], 'category_id' => $row['suggestion']['category']['id'],
            ];
        }
        [$cafe, $github] = array_keys($expected);
        $new = Category::where('name', 'Office expense')->sole()->id;
        $this->patchJson("/api/review-queue/$github/category", ['category_id' => $new])->assertOk();
        $this->postJson("/api/review-queue/$github/approve", $expected[$github])->assertConflict();
        $this->postJson("/api/review-queue/$github/approve", ['category_id' => $new])->assertUnprocessable();
        $this->postJson('/api/review-queue/approve-bulk', ['transaction_ids' => [$github]])->assertUnprocessable();
        $this->postJson('/api/review-queue/approve-bulk', ['transaction_ids' => [$github, $cafe], 'expected' => $expected])
            ->assertConflict();
        $this->assertDatabaseCount('journal_lines', 0);
        $this->postJson('/api/review-queue/approve-bulk', ['transaction_ids' => [$cafe], 'expected' => [$cafe => $expected[$cafe]]])
            ->assertOk()->assertExactJson(['approved_transaction_ids' => [$cafe], 'skipped_transaction_ids' => []]);
        $this->assertDatabaseMissing('journal_entries', ['transaction_id' => $github]);
        $this->assertDatabaseCount('journal_lines', 2);
        $this->assertDatabaseHas('transactions', ['id' => $github, 'category_id' => $new, 'status' => 'pending']);
        $row = $this->getJson('/api/review-queue')->json('data.0');
        $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.transaction.category_id', $new);
        $user->transactions()->findOrFail($github)->update(['amount_cents' => -456]);
        $this->postJson("/api/review-queue/$github/approve", ['category_id' => $new, 'revision' => $row['revision']])->assertConflict();
        $fresh = $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->json('data.0');
        $this->postJson('/api/review-queue/approve-bulk', [
            'transaction_ids' => [$github], 'expected' => [$github => ['category_id' => $new, 'revision' => $fresh['revision']]],
        ])->assertOk()->assertJsonPath('approved_transaction_ids', [$github]);
        $this->assertDatabaseHas('transactions', ['id' => $github, 'category_id' => $new, 'status' => 'approved']);
    }

    public function test_merchant_group_posts_confirmed_purchases_across_pages_and_keeps_credits_in_review(): void
    {
        $user = $this->customer();
        $accountId = $user->accounts()->where('code', '2000')->sole()->id;
        $rows = array_map(fn ($day) => "2026-01-$day,Air ticket $day,United Airlines,-42.$day", range(10, 20));
        $rows[] = '2026-01-21,Vendor refund,United Airlines,42.10';
        $this->postJson('/api/imports', ['account_id' => $accountId, 'file' => UploadedFile::fake()->createWithContent(
            'travel.csv', "date,description,merchant,amount\n".implode("\n", $rows)."\n",
        )])->assertAccepted();
        $category = Category::where('name', 'Travel')->sole();
        $user->suggestions()->whereHas('transaction', fn ($query) => $query->where('amount_cents', '<', 0))
            ->update(['confidence' => 74, 'suggested_category_id' => $category->id]);
        $this->getJson('/api/review-queue?per_page=5')->assertOk()->assertJsonPath('last_page', 3);
        $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonPath('total', 0);
        $group = $this->getJson('/api/review-queue?merchant=united%20%20airlines&per_page=100')
            ->assertOk()->assertJsonPath('total', 11)->json('data');

        $selected = array_slice($group, 0, 10);
        $expected = array_column($selected, 'revision');
        $ids = array_column(array_column($selected, 'transaction'), 'id');
        $input = ['transaction_ids' => $ids, 'expected' => array_combine($ids, $expected), 'category_id' => $category->id, 'approve' => true];
        $stale = $input;
        $stale['expected'][$ids[0]] = str_repeat('0', 64);
        $this->patchJson('/api/review-queue/categories', $stale)->assertConflict();
        $this->assertDatabaseCount('journal_entries', 0);

        $this->patchJson('/api/review-queue/categories', $input)->assertOk()
            ->assertJsonPath('skipped_transaction_ids', [])->assertJsonCount(10, 'approved_transaction_ids');
        $this->patchJson('/api/review-queue/categories', $input)->assertConflict();
        $this->getJson('/api/review-queue?merchant=United%20Airlines')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.transaction.id', $group[10]['transaction']['id']);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 2);
        $this->assertDatabaseCount('journal_entries', 10);
    }

    public function test_manual_accounts_preserve_history_and_restrict_foreign_or_controlled_changes(): void
    {
        $user = $this->customer();
        $data = ['name' => 'Second bank', 'type' => 'asset', 'code' => '1050'];
        $before = AuditLog::count();
        $id = $this->postJson('/api/accounts', $data)->assertCreated()->assertJsonPath('account.can_manage', true)->json('account.id');
        $this->postJson('/api/accounts', $data)->assertUnprocessable();
        $this->postJson('/api/accounts', $data + ['is_system' => true])->assertUnprocessable();
        $this->patchJson("/api/accounts/$id", ['name' => $data['name']])->assertOk();
        $this->assertSame($before + 1, AuditLog::count());
        $this->patchJson("/api/accounts/$id", ['name' => 'Studio bank'])->assertJsonPath('account.name', 'Studio bank');
        $this->patchJson('/api/accounts/'.$user->accounts()->where('code', '1000')->sole()->id, ['is_active' => false])->assertForbidden();
        $this->upload($id);
        $this->patchJson("/api/accounts/$id", ['is_active' => false])->assertConflict();
        $ids = $user->transactions()->pluck('id')->all();
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest($ids))->assertOk();
        $this->patchJson("/api/accounts/$id", ['is_active' => false])->assertOk()->assertJsonPath('account.can_import', false);
        $this->getJson('/api/accounts?importable=true')->assertJsonCount(2, 'data');
        $this->getJson('/api/chart-of-accounts?year=2026')->assertOk()->assertJsonFragment(['name' => 'Studio bank']);
        $this->getJson('/api/transactions?ledger_account_id='.$id)->assertJsonCount(2, 'data');
        $software = $user->accounts()->where('code', '5000')->sole();
        $this->getJson('/api/transactions?ledger_account_id='.$software->id)->assertJsonCount(1, 'data');
        $this->patchJson("/api/accounts/$id", ['is_active' => true])->assertJsonPath('account.can_import', true);
        $this->actingAs(User::factory()->create())->patchJson("/api/accounts/$id", ['name' => 'Invalid'])->assertNotFound();
        $this->getJson('/api/transactions?ledger_account_id='.$id)->assertNotFound();
    }

    public function test_duplicate_candidates_across_accounts_are_kept_out_of_bulk(): void
    {
        $user = $this->customer();
        foreach (['1000', '2000'] as $code) {
            $this->upload($user->accounts()->where('code', $code)->sole()->id);
        }
        $rows = $this->getJson('/api/review-queue')->assertOk()->json('data');
        $this->assertCount(4, $rows);
        foreach ($rows as $row) {
            $this->assertTrue($row['possible_overlap']);
        }
        $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/review-queue/approve-bulk', $this->bulkRequest($user->transactions()->pluck('id')->all()))
            ->assertConflict();
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_manual_bulk_can_review_matching_bank_rows_only_in_local_plaid_sandbox(): void
    {
        $user = $this->customer();
        $category = Category::where('name', 'Meals')->sole();
        $ids = [];
        foreach ([1, 2] as $number) {
            $connection = PlaidConnection::create([
                'user_id' => $user->id, 'item_id' => "fixture-item-$number",
                'access_token' => 'synthetic', 'status' => 'connected',
            ]);
            $account = $user->accounts()->make(['name' => 'Sandbox checking', 'code' => "P00000000$number", 'type' => 'asset']);
            $account->forceFill(['plaid_connection_id' => $connection->id, 'plaid_account_id' => "fixture-account-$number"])->save();
            $row = $user->transactions()->create([
                'account_id' => $account->id, 'description' => 'Sandbox meals', 'amount_cents' => -900,
                'transacted_at' => '2026-01-11', 'status' => 'pending', 'fingerprint' => hash('sha256', "fixture-row-$number"),
                'plaid_connection_id' => $connection->id, 'plaid_transaction_id' => "fixture-transaction-$number",
            ]);
            $row->suggestions()->create([
                'user_id' => $user->id, 'status' => 'pending', 'source' => 'ai', 'confidence' => 95,
                'suggested_category_id' => $category->id,
            ]);
            $ids[] = $row->id;
        }

        $body = $this->bulkRequest($ids);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('data.0.possible_overlap', false);
        config(['rasin.plaid.base_url' => 'https://production.plaid.com']);
        $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonCount(0, 'data');
        config(['rasin.plaid.base_url' => 'https://sandbox.plaid.com']);

        $environment = $this->app->environment();
        $this->app->instance('env', 'production');
        try {
            $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonCount(0, 'data');
            $this->postJson('/api/review-queue/approve-bulk', $body)->assertConflict();
        } finally {
            $this->app->instance('env', $environment);
        }

        $this->getJson('/api/review-queue?bulk_eligible=1')->assertOk()->assertJsonCount(2, 'data');
        $this->postJson('/api/review-queue/approve-bulk', $body)->assertOk()->assertExactJson([
            'approved_transaction_ids' => $ids, 'skipped_transaction_ids' => [],
        ]);
        $this->assertDatabaseCount('journal_entries', 2);
    }

    public function test_older_messages_stay_scoped_and_text_is_excluded_from_audits(): void
    {
        $user = $this->customer();
        $first = $user->chatMessages()->create(['role' => 'user', 'content' => 'Synthetic marker']);
        User::factory()->create()->chatMessages()->create(['role' => 'user', 'content' => 'Foreign question']);
        $last = $user->chatMessages()->create(['role' => 'assistant', 'content' => 'Demo response']);
        $this->getJson('/api/assistant/messages?before_id='.$last->id)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first->id);
        $this->assertStringNotContainsString('Synthetic marker', AuditLog::query()->get()->toJson());
    }

    public function test_closed_status_is_immutable_and_alternate_profile_cannot_change_email(): void
    {
        $user = $this->customer();
        $this->putJson('/user/profile-information', ['name' => 'Owner', 'email' => 'other@example.test'])
            ->assertUnprocessable();
        $user->forceFill(['anonymized_at' => now()])->save();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->postJson('/api/admin/users/'.$user->id.'/suspend')->assertForbidden();
        $this->assertNull($user->fresh()->suspended_at);
    }

    public function test_log_transport_never_receives_reset_links(): void
    {
        config(['mail.default' => 'log']);
        $this->postJson('/forgot-password', ['email' => User::factory()->create()->email])->assertStatus(503);
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_reset_link_is_trusted_encoded_generic_expiring_and_single_use(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'mail+qa@example.test']);
        $unknown = $this->postJson('/forgot-password', ['email' => 'unknown@example.test'])->assertOk()->json();
        $this->postJson('/forgot-password', ['email' => $user->email])->assertOk()->assertExactJson($unknown);
        $notification = Notification::sent($user, ResetPassword::class)->sole();
        $url = $notification->toMail($user)->actionUrl;
        $this->assertTrue(str_starts_with($url, rtrim(config('rasin.frontend_url'), '/').'/app/reset-password?'));
        parse_str(parse_url($url, PHP_URL_QUERY), $params);
        $this->assertSame($user->email, $params['email']);
        $password = Str::random(40);
        $params += ['password' => $password, 'password_confirmation' => $password];
        $this->postJson('/reset-password', $params)->assertOk();
        $this->postJson('/reset-password', $params)->assertUnprocessable();
        $this->postJson('/forgot-password', ['email' => $user->email])->assertOk();
        $params['token'] = Notification::sent($user, ResetPassword::class)->last()->token;
        $this->travel(2)->hours();
        $this->postJson('/reset-password', $params)->assertUnprocessable();
        $this->postJson('/login', ['email' => $user->email, 'password' => $password])->assertOk();
    }
}
