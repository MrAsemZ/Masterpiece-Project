<?php

namespace Tests\Feature;

use App\Jobs\SuggestWithGemini;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Categorization\GeminiCategorizer;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\CustomCategoryCreator;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\WithPaidBookkeeping;
use Tests\TestCase;

class GeminiTest extends TestCase
{
    use RefreshDatabase, WithPaidBookkeeping;

    private User $customer;

    private const ANSWER = ['category' => 'Travel', 'confidence' => 100, 'reason' => 'Passenger rail fare.'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        config([
            'queue.default' => 'database',
            'rasin.categorizer' => 'gemini',
            'rasin.assistant' => 'demo',
            'rasin.gemini.api_key' => bin2hex(random_bytes(20)),
            'rasin.gemini.model' => 'gemini-3.5-flash-lite',
        ]);
        $this->seed(CategorySeeder::class);
        $this->customer = User::factory()->create();
        $this->actingAs($this->customer);
    }

    public function test_csv_queues_only_unmatched_rows_and_a_valid_answer_never_approves_or_posts(): void
    {
        $other = User::factory()->create();
        app(CustomCategoryCreator::class)->create($other, 'Private category', 'expense');
        $category = Category::where('name', 'Travel')->firstOrFail();
        $this->postJson('/api/rules', ['merchant' => 'Starbucks', 'category_id' => $category->id])->assertCreated();
        Http::fake(['*' => Http::response($this->response(json_encode(self::ANSWER)))]);

        $transaction = $this->import("2026-10-10,Coffee,Starbucks,-10\n2026-10-10,GitHub,GitHub,-20\n");
        Queue::assertPushed(SuggestWithGemini::class, 1);
        Queue::assertPushedOn('gemini', SuggestWithGemini::class, fn ($job) =>
            $job->transactionId === $transaction->id && $job->userId === $this->customer->id);
        Http::assertNothingSent();
        $this->assertNull($transaction->pendingSuggestion->suggested_category_id);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonPath('ai_suggestions_enabled', true)
            ->assertJsonFragment(['source' => 'rule']);
        $audits = AuditLog::count();
        $job = Queue::pushed(SuggestWithGemini::class)->sole();
        $this->assertStringNotContainsString('North Railway', serialize($job));
        $job->handle(app(GeminiCategorizer::class));
        $job->handle(app(GeminiCategorizer::class));

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            $body = $request->data();
            $this->assertSame('https://generativelanguage.googleapis.com/v1beta/models/gemini-3.5-flash-lite:generateContent', $request->url());
            $this->assertTrue($request->hasHeader('x-goog-api-key', config('rasin.gemini.api_key')));
            $this->assertStringNotContainsString($this->customer->email, $request->body());
            $this->assertStringNotContainsString('Private category', $request->body());
            $this->assertSame('application/json', $body['generationConfig']['responseMimeType']);
            $this->assertContains('Travel', $body['generationConfig']['responseJsonSchema']['properties']['category']['enum']);
            $this->assertSame([
                'date' => '2026-10-10', 'description' => 'Train ticket',
                'merchant' => 'North Railway', 'amount_cents' => -1325,
            ], json_decode($body['contents'][0]['parts'][0]['text'], true));

            return true;
        });
        $this->assertSame(['ai', 'rule', 'rule'], $this->customer->suggestions()->orderBy('transaction_id')->pluck('source')->all());
        $suggestion = $transaction->refresh()->pendingSuggestion;
        $this->assertSame('pending', $transaction->status);
        $this->assertNull($transaction->category_id);
        $this->assertSame('gemini-3.5-flash-lite', $suggestion->ai_model);
        $this->assertSame($category->id, $suggestion->suggested_category_id);
        $this->assertSame(100, $suggestion->confidence);
        $this->getJson('/api/review-queue')->assertOk()->assertJsonFragment(['source' => 'ai']);
        $this->assertSame($audits + 1, AuditLog::count());
        $this->assertDatabaseCount('journal_entries', 0);
        $this->assertDatabaseCount('journal_lines', 0);
    }

    public function test_review_sources_distinguish_real_categories_from_placeholders_across_pages(): void
    {
        Http::fake(['*' => Http::response($this->response(json_encode(self::ANSWER)))]);
        $row = $this->import("2026-10-11,GitHub,GitHub,-20\n2026-10-12,Vendor refund,Vendor,7\n");
        $this->getJson('/api/review-queue?per_page=1')->assertOk()
            ->assertJsonPath('source_counts', ['ai' => 0, 'rule' => 1, 'none' => 2]);
        Queue::pushed(SuggestWithGemini::class)->sole()->handle(app(GeminiCategorizer::class));

        $this->getJson('/api/review-queue?source=ai&per_page=1')->assertOk()
            ->assertJsonPath('counts.pending', 3)->assertJsonPath('total', 1)
            ->assertJsonPath('source_counts', ['ai' => 1, 'rule' => 1, 'none' => 1])
            ->assertJsonPath('data.0.transaction.id', $row->id)
            ->assertJsonPath('data.0.transaction.status', 'pending')
            ->assertJsonPath('data.0.suggestion.confidence', 100);
        $this->getJson('/api/review-queue?source=none')->assertOk()
            ->assertJsonPath('total', 1)->assertJsonPath('data.0.suggestion_state', 'manual');
        $this->getJson('/api/review-queue?source=rule&from=2026-10-11&to=2026-10-11')->assertOk()
            ->assertJsonPath('source_counts', ['ai' => 0, 'rule' => 1, 'none' => 0]);
        $this->getJson('/api/review-queue?source=unknown')->assertUnprocessable();
        $this->actingAs(User::factory()->create())->getJson('/api/review-queue?source=ai')->assertOk()
            ->assertJsonPath('total', 0)->assertJsonPath('source_counts', ['ai' => 0, 'rule' => 0, 'none' => 0]);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_delayed_job_blocks_duplicate_retry_and_reports_final_worker_failure(): void
    {
        $row = $this->import();
        $job = Queue::pushed(SuggestWithGemini::class)->sole();
        $this->travel(91)->seconds();
        $this->getJson('/api/review-queue')->assertOk()
            ->assertJsonPath('data.0.suggestion_state', 'delayed')
            ->assertJsonPath('data.0.can_request_suggestion', false);
        $this->postJson('/api/review-queue/'.$row->id.'/suggest', [
            'revision' => $this->revision($row),
        ])->assertConflict();
        $job->failed(new \RuntimeException('Test failure'));
        $this->getJson('/api/review-queue')->assertOk()
            ->assertJsonPath('data.0.suggestion_state', 'unavailable')
            ->assertJsonPath('data.0.can_request_suggestion', true);
        Queue::assertPushed(SuggestWithGemini::class, 1);
        Http::assertNothingSent();
    }

    public function test_disabled_or_incomplete_config_sync_queue_and_rollback_never_dispatch(): void
    {
        Http::fake();
        $service = app(TransactionSuggestion::class);
        foreach ([
            'rasin.categorizer' => 'rule', 'rasin.gemini.api_key' => '', 'rasin.gemini.model' => '../other', 'queue.default' => 'sync',
        ] as $setting => $value) {
            $original = config($setting);
            config([$setting => $value]);
            $service->queueUnmatched([1], $this->customer->id);
            config([$setting => $original]);
        }
        DB::beginTransaction();
        $service->queueUnmatched([1], $this->customer->id);
        Queue::assertNothingPushed();
        DB::rollBack();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    public function test_ambiguous_text_blocks_incidental_keyword_matches_and_model_suggestions(): void
    {
        Http::fake();
        $this->import("2026-10-10,Processor settlement,GitHub,-10\n2026-10-10,Reimbursement,Starbucks,10\n"
            ."2026-10-10,Vendor refund,Office Depot,30\n2026-10-10,Personal transfer,Hotel,40\n2026-10-10,Stripe payout,Stripe,50\n");
        $manual = $this->customer->suggestions()->where('ai_model', 'manual-review')->get();
        $this->assertCount(5, $manual);
        foreach ($manual as $row) {
            $this->assertSame(0, $row->confidence);
            $this->assertNull($row->suggested_category_id);
        }
        Queue::assertPushed(SuggestWithGemini::class, 1);
        Http::assertNothingSent();
    }

    public function test_mixed_purpose_and_direction_conflicts_stay_out_of_bulk_approval(): void
    {
        $this->import("2026-10-10,Personal coffee,Cafe,-6\n2026-10-11,Coffee machine capital equipment,Shop,-40\n"
            ."2026-10-12,Payment for consulting project,Studio,-100\n2026-10-13,Coffee,Cafe,8\n"
            ."2026-10-14,Payment for consulting project,Studio,100\n2026-10-15,Annual software renewal,Studio,-55\n"
            ."2026-10-16,Owner withdrawal,Bank,-60\n");
        $manual = $this->customer->suggestions()->where('ai_model', 'manual-review')->get();
        $this->assertCount(4, $manual);
        $this->assertTrue($manual->every(fn ($row) => ! $row->suggested_category_id && $row->confidence === 0));
        $this->assertSame(['Service income', 'Software & subscriptions', "Owner's draw"],
            $this->customer->suggestions()->where('confidence', '>=', 80)->orderBy('id')
                ->with('suggestedCategory')->get()->pluck('suggestedCategory.name')->all());
        Queue::assertPushed(SuggestWithGemini::class, 1);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_unmatched_plaid_rows_are_queued_only_after_commit(): void
    {
        Http::fake();
        $row = new Transaction(['description' => 'Train ticket', 'plaid_connection_id' => 1, 'user_id' => $this->customer->id]);
        $row->id = 123;
        DB::transaction(function () use ($row): void {
            $suggestion = app(TransactionSuggestion::class)->attributes($row, collect());
            $this->assertNull($suggestion['suggested_category_id']);
            Queue::assertNothingPushed();
        });
        Queue::assertPushedOn('gemini', SuggestWithGemini::class, fn ($job) => $job->transactionId === 123);
        Http::assertNothingSent();
    }

    public function test_superseded_bank_job_skips_http_before_categorizing_the_latest_input(): void
    {
        $row = $this->import();
        $row->plaid_connection_id = 1;
        $service = app(TransactionSuggestion::class);
        $service->attributes($row, collect());
        $old = Queue::pushed(SuggestWithGemini::class)->last();
        $row->refresh()->update(['description' => 'Business train ticket']);
        $row->plaid_connection_id = 1;
        $service->attributes($row, collect());
        $new = Queue::pushed(SuggestWithGemini::class)->last();

        Http::fake(['*' => Http::response($this->response(json_encode(self::ANSWER)))]);
        $old->handle(app(GeminiCategorizer::class));
        Http::assertNothingSent();
        $new->handle(app(GeminiCategorizer::class));
        Http::assertSentCount(1);
        $this->assertSame('ai', $row->fresh()->pendingSuggestion->source);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_invalid_categories_bad_schema_and_provider_errors_keep_the_local_suggestion(): void
    {
        $transaction = $this->import();
        $before = $transaction->pendingSuggestion->getAttributes();
        $audits = AuditLog::count();
        $sequence = Http::sequence();
        $invalid = [
            ['confidence' => -1], ['confidence' => 101], ['confidence' => '90'],
            ['category' => 'Private category'], ['category' => 'No match'], ['reason' => ' '],
            ['reason' => str_repeat('x', 201)], ['reason' => '<script>'], ['status' => 'approved'],
        ];
        foreach ($invalid as $override) {
            $sequence->push($this->response(json_encode($override + self::ANSWER)));
        }
        $sequence->push($this->response('invalid JSON'))
            ->push($this->response(json_encode(self::ANSWER), 'SAFETY'))
            ->push(['error' => 'Too many requests'], 429)->push('', 500)->pushFailedConnection('Operation timed out');
        Http::fake(['*' => $sequence]);
        $job = Queue::pushed(SuggestWithGemini::class)->sole();
        for ($i = 0; $i < count($invalid) + 5; $i++) {
            $job->handle(app(GeminiCategorizer::class));
            $this->assertSame($before, $transaction->pendingSuggestion->refresh()->getAttributes());
        }
        $this->assertTrue($sequence->isEmpty());
        $this->assertSame($audits, AuditLog::count());
    }

    public function test_foreign_owner_sensitive_text_and_ineligible_rows_are_skipped_before_http(): void
    {
        Http::fake();
        $row = $this->import();
        $categorizer = app(GeminiCategorizer::class);
        (new SuggestWithGemini($row->id, User::factory()->create()->id))->handle($categorizer);
        $job = Queue::pushed(SuggestWithGemini::class)->sole();
        $row->update(['merchant' => 'someone@example.com']);
        $job->handle($categorizer);
        $row->update(['merchant' => 'Rail', 'bank_feed_state' => 'removed']);
        $job->handle($categorizer);
        $row->update(['bank_feed_state' => null, 'category_id' => Category::firstOrFail()->id]);
        $job->handle($categorizer);
        $row->update(['category_id' => null, 'status' => 'approved']);
        $job->handle($categorizer);
        Http::assertNothingSent();
        $this->assertSame('rule', $row->pendingSuggestion->source);
    }

    public function test_a_changed_transaction_or_rejected_suggestion_wins_during_http(): void
    {
        $transaction = $this->import();
        $job = Queue::pushed(SuggestWithGemini::class)->sole();
        $requests = 0;
        Http::fake(function () use ($transaction, &$requests) {
            if (++$requests === 1) {
                $transaction->update(['description' => 'Different purchase']);
            } else {
                $transaction->pendingSuggestion->update(['status' => 'rejected']);
            }

            return Http::response($this->response(json_encode(self::ANSWER)));
        });
        $job->handle(app(GeminiCategorizer::class));
        $job->handle(app(GeminiCategorizer::class));
        $job->handle(app(GeminiCategorizer::class));
        $this->assertSame(2, $requests);
        $this->assertSame('rule', $transaction->suggestions()->sole()->source);
        $this->assertDatabaseCount('journal_entries', 0);
    }

    public function test_assistant_uses_an_independent_opt_in_and_sends_only_the_explicit_question(): void
    {
        $this->getJson('/api/assistant/messages')->assertOk()->assertJsonPath('provider', 'demo');
        config(['rasin.assistant' => 'gemini', 'rasin.categorizer' => 'rule']);
        $this->getJson('/api/assistant/messages')->assertOk()->assertJsonPath('provider', 'gemini');
        $question = 'How do I review a purchase?';
        $this->postJson('/api/assistant/messages', compact('question'))->assertConflict();
        $this->import()->update(['status' => 'approved']);
        $this->customer->chatMessages()->create(['role' => 'user', 'content' => 'Previous question']);
        $level = DB::transactionLevel();
        $reply = 'Open Review and choose a category.';
        Http::fake(function (Request $request) use ($question, $reply, $level) {
            $this->assertSame($level, DB::transactionLevel());
            $this->assertSame([['role' => 'user', 'parts' => [['text' => $question]]]], $request->data()['contents']);
            foreach ([$this->customer->email, 'North Railway', 'Previous question'] as $private) {
                $this->assertStringNotContainsString($private, $request->body());
            }

            return Http::response($this->response($reply));
        });
        $before = AuditLog::count();
        $this->postJson('/api/assistant/messages', compact('question'))->assertCreated()
            ->assertJsonPath('messages.1.content', $reply)->assertJsonPath('messages.1.source', null)
            ->assertJsonPath('messages.1.provider', 'gemini')->assertJsonPath('messages.0.provider', null);
        $this->assertSame('gemini-3.5-flash-lite', $this->customer->chatMessages()->latest('id')->firstOrFail()->ai_model);
        $this->assertSame($before + 2, AuditLog::count());
        Queue::assertNothingPushed();
        Http::assertSentCount(1);
    }

    public function test_sensitive_questions_and_failed_replies_never_save_half_a_conversation(): void
    {
        $this->import()->update(['status' => 'approved']);
        config(['rasin.assistant' => 'gemini']);
        Http::fake(['*' => Http::failedConnection()]);
        $this->postJson('/api/assistant/messages', ['question' => 'Contact me at someone@example.com'])
            ->assertUnprocessable()->assertJsonValidationErrors('question');
        Http::assertNothingSent();
        $this->postJson('/api/assistant/messages', ['question' => 'Where do I approve a purchase?'])
            ->assertStatus(503)->assertJsonPath('message', 'The assistant could not answer. Try again later.');
        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_manual_retry_is_revision_bound_scoped_and_deduplicated(): void
    {
        config(['rasin.categorizer' => 'rule']);
        $row = $this->import();
        $url = '/api/review-queue/'.$row->id.'/suggest';
        $payload = ['revision' => $this->revision($row)];
        config(['rasin.categorizer' => 'gemini']);
        $this->actingAs(User::factory()->create())->postJson($url, $payload)->assertNotFound();
        $this->actingAs($this->customer)->postJson($url, $payload)->assertAccepted();
        $this->postJson($url, $payload)->assertConflict();
        Queue::assertPushed(SuggestWithGemini::class, 1);
        $this->getJson('/api/review-queue')->assertJsonPath('data.0.suggestion_state', 'queued');
        $row->update(['description' => 'Changed after request']);
        Queue::pushed(SuggestWithGemini::class)->sole()->handle(app(GeminiCategorizer::class));
        Http::assertNothingSent();
        $this->assertDatabaseCount('journal_entries', 0);
    }

    private function import(string $extraRows = ''): Transaction
    {
        $account = $this->customer->accounts()->create(['name' => 'Checking', 'code' => '1000', 'type' => 'asset']);
        $csv = "date,description,merchant,amount\n2026-10-10,Train ticket,North Railway,-13.25\n".$extraRows;
        $this->post('/api/imports', [
            'account_id' => $account->id,
            'file' => UploadedFile::fake()->createWithContent('bank.csv', $csv),
        ], ['Accept' => 'application/json'])->assertAccepted();

        return $this->customer->transactions()->where('description', 'Train ticket')->sole();
    }

    private function response(string $text, string $finishReason = 'STOP'): array
    {
        return ['candidates' => [['finishReason' => $finishReason, 'content' => ['parts' => [['text' => $text]]]]]];
    }
}
