<?php

namespace Tests\Feature;

use App\Jobs\SuggestWithGemini;
use App\Models\Category;
use App\Models\PlaidConnection;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Banking\PlaidSync;
use App\Services\Categorization\GeminiCategorizer;
use App\Services\Review\PurchaseAutoApproval;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class PurchaseRulesTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    private User $owner;
    private Category $meals;
    private int $accountId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now('UTC')->setDate(2026, 10, 1)->startOfDay());
        $this->seed(CategorySeeder::class);
        $this->owner = User::factory()->create();
        $this->actingAs($this->owner);
        $this->meals = Category::whereNull('user_id')->where('name', 'Meals')->sole();
        $this->accountId = $this->owner->accounts()->create(['name' => 'Bank', 'type' => 'asset', 'code' => '1000'])->id;
        $this->owner->accounts()->create([
            'name' => 'Meals', 'type' => 'expense', 'code' => $this->meals->account_code, 'category_id' => $this->meals->id,
        ]);
    }

    public function test_meals_requires_consent_fresh_ai_suggestion_and_inclusive_threshold(): void
    {
        $old = $this->purchase('before', 100);
        $rule = $this->postJson('/api/purchase-rules', ['kind' => 'meals'])->assertCreated()
            ->assertJsonPath('rule.enabled', false)->json('rule.id');
        $paused = $this->purchase('paused', 100);
        app(PurchaseAutoApproval::class)->apply($this->owner->id, $paused->id, true);
        $this->assertSame('pending', $paused->fresh()->status);
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => true])->assertOk()
            ->assertJsonPath('rule.first_purchase_date', '2026-10-01');

        $exact = $this->purchase('exact same day', 95, date: '2026-10-01');
        $skips = [$old, $this->purchase('low', 94), $this->purchase('keyword', 100, 'rule'),
            $this->purchase('dated before activation', 99, date: '2026-09-30'), $this->purchase('changed by bank', 99, bankState: 'needs_attention')];
        foreach ([$exact, ...$skips, $exact] as $row) {
            app(PurchaseAutoApproval::class)->apply($this->owner->id, $row->id, true);
        }
        $this->assertSame('approved', $exact->fresh()->status);
        $this->assertSame(1, $exact->journalEntries()->count());
        foreach ($skips as $row) {
            $this->assertSame('pending', $row->fresh()->status);
        }
        $this->getJson('/api/transactions?status=approved')->assertOk()
            ->assertJsonPath('data.0.auto_approval.rule_id', $rule)
            ->assertJsonPath('data.0.auto_approval.kind', 'meals');
        $actor = User::factory()->create();
        $this->actingAs($actor)->patchJson("/api/purchase-rules/{$rule}", ['enabled' => false])->assertNotFound();
        $this->getJson('/api/purchase-rules')->assertExactJson(['data' => []]);
    }

    public function test_recurring_rule_imports_only_the_exact_match_and_skips_duplicates_after_full_ingest(): void
    {
        Queue::fake();
        $rule = $this->postJson('/api/purchase-rules', [
            'kind' => 'recurring', 'merchant' => 'Tea House', 'amount_cents' => 1200, 'category_id' => $this->meals->id,
        ])->assertCreated()->json('rule.id');
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => true])->assertOk();
        $file = UploadedFile::fake()->createWithContent('purchases.csv', implode("\n", [
            'date,description,merchant,amount',
            '2026-10-01,Exact recurring,  TEA   HOUSE  ,-12.00',
            '2026-10-03,Different amount,Tea House,-12.01',
            '2026-10-04,Repeat,Tea House,-12.00',
            '2026-10-04,Repeat,Tea House,-12.00',
        ])."\n");
        $this->postJson('/api/imports', ['account_id' => $this->accountId, 'file' => $file])->assertAccepted();
        $this->assertSame(1, $this->owner->transactions()->where('status', 'approved')->count());
        $this->assertSame(3, $this->owner->transactions()->where('status', 'pending')->count());
        Queue::assertNothingPushed();
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 3);
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => false])->assertOk()->assertJsonPath('rule.enabled', false);
        $later = $this->purchase('after pause', 100, merchant: 'Tea House', amount: -1200);
        app(PurchaseAutoApproval::class)->apply($this->owner->id, $later->id, true);
        $this->assertSame('pending', $later->fresh()->status);
    }

    public function test_a_new_card_purchase_matching_an_exact_rule_bypasses_review_on_sync(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        config(['rasin.plaid.base_url' => 'https://sandbox.plaid.com', 'rasin.plaid.client_id' => 'fixture', 'rasin.plaid.secret' => 'fixture']);
        $rule = $this->postJson('/api/purchase-rules', [
            'kind' => 'exact', 'merchant' => 'Tea House', 'amount_cents' => 1200, 'category_id' => $this->meals->id,
        ])->assertCreated()->json('rule.id');
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => true])->assertOk();
        $connection = PlaidConnection::create([
            'user_id' => $this->owner->id, 'item_id' => 'rule-test-item', 'access_token' => 'fixture', 'status' => 'connected',
        ]);
        $purchase = [
            'account_id' => 'rule-test-account', 'transaction_id' => 'rule-test-purchase', 'name' => 'Tea House',
            'merchant_name' => 'Tea House', 'iso_currency_code' => 'USD', 'amount' => 12, 'date' => '2026-10-01', 'pending' => false,
        ];
        Http::fake(['sandbox.plaid.com/transactions/sync' => Http::response([
            'accounts' => [['account_id' => 'rule-test-account', 'name' => 'Business Card', 'type' => 'credit']],
            'added' => [$purchase], 'next_cursor' => 'synced', 'has_more' => false,
        ])]);

        app(PlaidSync::class)->run($connection->id);
        app(PlaidSync::class)->run($connection->id);

        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 0);
        $this->getJson('/api/transactions?status=approved')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.auto_approval.rule_id', $rule);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_the_meals_ai_job_posts_matches_and_keeps_lower_confidence_in_review(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'queue.default' => 'database', 'rasin.categorizer' => 'gemini',
            'rasin.gemini.api_key' => bin2hex(random_bytes(20)), 'rasin.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
        $answers = Http::sequence();
        foreach ([95, 94] as $confidence) {
            $answer = json_encode(['category' => 'Meals', 'confidence' => $confidence, 'reason' => 'Cafe purchase.']);
            $answers->push(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => $answer]]]]]]);
        }
        Http::fake(['*' => $answers]);
        $this->postJson('/api/rules', ['merchant' => 'Cafe One', 'category_id' => $this->meals->id])->assertCreated();
        $rule = $this->postJson('/api/purchase-rules', ['kind' => 'meals'])->assertCreated()->json('rule.id');
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => true])->assertOk();
        $this->postJson('/api/imports', ['account_id' => $this->accountId, 'file' => UploadedFile::fake()->createWithContent(
            'meals.csv', "date,description,merchant,amount\n2026-10-01,Cafe one,Cafe One,-13.25\n2026-10-01,Cafe two,Cafe,-14.25\n",
        )])->assertAccepted();
        Queue::assertPushed(SuggestWithGemini::class, 2);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('data.0.suggestion_state', 'queued');

        foreach (Queue::pushed(SuggestWithGemini::class) as $job) {
            $job->handle(app(GeminiCategorizer::class));
            $job->handle(app(GeminiCategorizer::class));
        }

        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.suggestion.confidence', 94);
        $this->getJson('/api/transactions?status=approved')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.auto_approval.rule_id', $rule);
        $this->assertDatabaseCount('journal_entries', 1);
    }

    public function test_custom_ai_rule_accepts_85_and_approves_only_at_or_above_the_saved_threshold(): void
    {
        $definition = ['kind' => 'ai_category', 'category_id' => $this->meals->id];
        $this->postJson('/api/purchase-rules', $definition + ['minimum_confidence' => 84])->assertUnprocessable();
        $this->postJson('/api/purchase-rules', $definition + ['minimum_confidence' => 101])->assertUnprocessable();
        $rule = $this->postJson('/api/purchase-rules', $definition + ['minimum_confidence' => 95])
            ->assertCreated()->json('rule.id');
        $this->patchJson("/api/purchase-rules/{$rule}", $definition + ['minimum_confidence' => 85])
            ->assertOk()->assertJsonPath('rule.enabled', false)->assertJsonPath('rule.minimum_confidence', 85);
        $this->patchJson("/api/purchase-rules/{$rule}", ['enabled' => true])->assertOk();

        $atThreshold = $this->purchase('at threshold', 85);
        $belowThreshold = $this->purchase('below threshold', 84);
        foreach ([$atThreshold, $belowThreshold] as $purchase) {
            app(PurchaseAutoApproval::class)->apply($this->owner->id, $purchase->id, true);
        }
        $this->assertSame('approved', $atThreshold->fresh()->status);
        $this->assertSame(1, $atThreshold->journalEntries()->count());
        $this->assertSame('pending', $belowThreshold->fresh()->status);
    }

    private function purchase(string $name, int $confidence, string $source = 'ai', string $date = '2026-10-02',
        ?string $bankState = null, ?string $merchant = null, int $amount = -525): Transaction
    {
        $row = $this->owner->transactions()->create([
            'account_id' => $this->accountId, 'transacted_at' => $date, 'description' => $name,
            'merchant' => $merchant, 'amount_cents' => $amount, 'fingerprint' => hash('sha256', $name),
            'status' => 'pending', 'bank_feed_state' => $bankState,
        ]);
        $row->suggestions()->create([
            'user_id' => $this->owner->id, 'status' => 'pending', 'source' => $source,
            'ai_model' => $source === 'ai' ? 'fixture-ai' : 'keyword-rules', 'confidence' => $confidence,
            'suggested_category_id' => $this->meals->id,
        ]);

        return $row;
    }
}
