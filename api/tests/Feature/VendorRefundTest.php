<?php

namespace Tests\Feature;

use App\Actions\Fortify\CreateNewUser;
use App\Models\Category;
use App\Models\PlaidConnection;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Banking\PlaidSync;
use App\Services\Review\ReviewRevision;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

#[Group('refund-schema')]
class VendorRefundTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    private User $owner;
    private int $card;
    private Category $travel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 20));
        $this->seed(CategorySeeder::class);
        $password = Str::random(32);
        $this->owner = app(CreateNewUser::class)->create([
            'name' => 'Fixture Customer', 'business_name' => 'Fixture Books', 'email' => 'refunds@example.test',
            'password' => $password, 'password_confirmation' => $password,
        ]);
        $this->actingAs($this->owner);
        $this->card = $this->owner->accounts()->where('code', '2000')->sole()->id;
        $this->travel = Category::whereNull('user_id')->where('name', 'Travel')->sole();
    }

    public function test_one_full_refund_posts_to_the_original_travel_account_before_review(): void
    {
        $purchase = $this->approve($this->import('2026-12-01,Ticket ABC123,United Airlines,-420.00'));
        $credit = '2026-12-15,Vendor refund ABC123,United Airlines,420.00';
        $refund = $this->import($credit);
        $this->import($credit);

        $this->assertSame($purchase->id, $refund->refund_of_transaction_id);
        $this->assertRefundPosting($purchase, $refund);
        $this->assertDatabaseCount('journal_entries', 2);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/transactions?status=approved')->assertOk()->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.refund_of_transaction_id', $purchase->id)->assertJsonPath('data.0.category.name', 'Travel');
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.expenses_cents', 0)
            ->assertJsonPath('totals.revenue_cents', 0)->assertJsonPath('totals.net_profit_cents', 0);
    }

    public function test_ambiguous_credit_requires_selection_and_rejects_stale_confirmation(): void
    {
        $first = $this->approve($this->import('2026-12-01,Ticket ABC123,United Airlines,-420.00'));
        $second = $this->approve($this->import('2026-12-02,Ticket XYZ789,United Airlines,-420.00'));
        $refund = $this->import('2026-12-15,United Airlines vendor refund,United Airlines,420.00');
        $review = $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 1)->json('data.0');
        $this->assertSame([$first->id, $second->id], array_column($review['refund_review']['purchases'], 'id'));
        $this->assertSame('pending', $refund->status);
        $this->assertDatabaseCount('journal_entries', 2);

        $url = "/api/review-queue/{$refund->id}/resolution";
        $data = ['action' => 'record_refund', 'original_purchase_id' => $first->id];
        $this->patchJson($url, $data + ['revision' => str_repeat('0', 64)])->assertConflict();
        $this->patchJson($url, $data + ['revision' => $review['revision']])->assertOk()
            ->assertJsonPath('transaction.refund_of_transaction_id', $first->id)->assertJsonPath('transaction.status', 'approved');
        $this->patchJson($url, $data + ['revision' => $review['revision']])->assertNotFound();
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('journal_entries', 3);
        $this->getJson('/api/dashboard?year=2026')->assertOk()->assertJsonPath('totals.expenses_cents', 42000);
    }

    public function test_partial_cross_year_and_repeated_credits_stay_in_review(): void
    {
        $this->approve($this->import('2025-12-20,Ticket from last year,United Airlines,-420.00'));
        $pastYear = $this->import('2026-01-03,Ticket refund,United Airlines,420.00');
        $current = $this->approve($this->import('2026-12-01,Ticket ABC123,United Airlines,-420.00'));
        $partial = $this->import('2026-12-15,Partial vendor refund,United Airlines,120.00');
        $full = $this->import('2026-12-16,Full vendor refund,United Airlines,420.00');
        $repeated = $this->import('2026-12-17,Repeated vendor refund,United Airlines,420.00');

        $this->assertSame($current->id, $full->refund_of_transaction_id);
        foreach ([$partial, $pastYear, $repeated] as $credit) {
            $this->assertSame('pending', $credit->status);
            $this->assertNull($credit->refund_of_transaction_id);
        }
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 3);
        $this->assertDatabaseCount('journal_entries', 3);
    }

    public function test_plaid_sync_posts_signed_credit_once_with_the_original_purchase(): void
    {
        config(['rasin.plaid.base_url' => 'https://sandbox.plaid.com', 'rasin.plaid.client_id' => 'fixture', 'rasin.plaid.secret' => 'fixture']);
        Http::preventStrayRequests();
        $connection = PlaidConnection::create([
            'user_id' => $this->owner->id, 'item_id' => 'airline-fixture', 'access_token' => 'fixture', 'status' => 'connected',
        ]);
        $purchase = [
            'account_id' => 'card-1', 'transaction_id' => 'card-purchase', 'name' => 'Ticket ABC123', 'merchant_name' => 'United Airlines',
            'iso_currency_code' => 'USD', 'amount' => 420, 'date' => '2026-12-01', 'pending' => false,
        ];
        $refund = array_replace($purchase, ['transaction_id' => 'card-refund', 'name' => 'United Airlines refund', 'amount' => -420, 'date' => '2026-12-15']);
        Http::fake(['sandbox.plaid.com/transactions/sync' => Http::sequence()
            ->push(['accounts' => [['account_id' => 'card-1', 'name' => 'Business Card', 'type' => 'credit']],
                'added' => [$purchase], 'next_cursor' => 'purchased', 'has_more' => false])
            ->push(['added' => [$refund], 'next_cursor' => 'refunded', 'has_more' => false])
            ->push(['added' => [$refund], 'next_cursor' => 'replayed', 'has_more' => false])]);

        $sync = app(PlaidSync::class);
        $sync->run($connection->id);
        $original = $this->approve($this->owner->transactions()->sole());
        $sync->run($connection->id);
        $sync->run($connection->id);

        $this->assertRefundPosting($original, $this->owner->transactions()->where('plaid_transaction_id', 'card-refund')->sole());
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 0);
        $this->assertDatabaseCount('journal_entries', 2);
    }

    private function import(string $row): Transaction
    {
        $this->postJson('/api/imports', ['account_id' => $this->card, 'file' => UploadedFile::fake()->createWithContent(
            'card.csv', "date,description,merchant,amount\n".$row."\n",
        )])->assertAccepted();

        return $this->owner->transactions()->latest('id')->firstOrFail();
    }

    private function approve(Transaction $purchase): Transaction
    {
        $this->postJson("/api/review-queue/{$purchase->id}/approve", [
            'category_id' => $this->travel->id, 'revision' => ReviewRevision::for($purchase->load('pendingSuggestion')),
        ])->assertOk();

        return $purchase->refresh();
    }

    private function assertRefundPosting(Transaction $purchase, Transaction $refund): void
    {
        $this->assertSame('approved', $refund->status);
        $this->assertSame($purchase->id, $refund->refund_of_transaction_id);
        $this->assertSame($this->travel->id, $refund->category_id);
        $accountLines = $refund->journalEntries()->sole()->lines()->get()->keyBy('account_id');
        foreach ($purchase->journalEntries()->sole()->lines as $original) {
            $reverse = $accountLines[$original->account_id];
            $this->assertSame($original->debit_cents, $reverse->credit_cents);
            $this->assertSame($original->credit_cents, $reverse->debit_cents);
        }
    }
}
