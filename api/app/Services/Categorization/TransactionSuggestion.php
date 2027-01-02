<?php

namespace App\Services\Categorization;

use App\Jobs\SuggestWithGemini;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\VendorRefundLink;
use App\Services\Review\PurchaseAutoApproval;
use App\Services\Review\ReviewRevision;
use App\Services\Gemini\GeminiClient;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Throwable;

class TransactionSuggestion
{
    public function __construct(
        private Categorizer $categorizer,
        private MerchantRules $rules,
        private GeminiClient $gemini,
        private PurchaseAutoApproval $automation,
    ) {}

    public function attributes(Transaction $transaction, Collection $merchantCategories, bool $newPurchase = false): array
    {
        if (VendorRefundLink::isCredit($transaction)) {
            return $this->categorizer->suggest($transaction->description, $transaction->merchant, $transaction->amount_cents);
        }

        $match = $this->rules->normalize($transaction->merchant ?? $transaction->description);
        $rule = $merchantCategories->get($match);
        $bankInput = $transaction->plaid_connection_id !== null ? ReviewRevision::bankInput($transaction) : null;

        if ($rule !== null && $transaction->amount_cents !== 0
            && ($rule['kind'] === 'income') === ($transaction->amount_cents > 0)) {
            if ($newPurchase) {
                $this->queueRuleConfirmation($transaction, $rule['category_id'], $bankInput);
            }
            return [
                'suggested_category_id' => $rule['category_id'],
                'confidence' => 100,
                'reason' => 'Matched your merchant rule.',
                'source' => 'rule',
                'ai_model' => 'merchant-rules',
            ];
        }

        $result = $this->categorizer->suggest($transaction->description, $transaction->merchant, $transaction->amount_cents);
        $keywordCategory = $result['suggested_category_id'];
        if ($newPurchase && $result['ai_model'] === 'keyword-rules' && $keywordCategory !== null) {
            $this->queueRuleConfirmation($transaction, (int) $keywordCategory, $bankInput);
        } elseif ($this->needsModel($result) && $bankInput !== null && $transaction->category_id === null) {
            $this->queueUnmatched([$transaction->id], (int) $transaction->user_id, $bankInput, $newPurchase);
        }

        return $result;
    }

    private function queueRuleConfirmation(Transaction $transaction, int $categoryId, ?string $bankInput): void
    {
        if ($transaction->amount_cents < 0 && $this->modelQueueEnabled() && $this->automation->wantsAiConfirmation($transaction, $categoryId)) {
            $this->queueUnmatched([$transaction->id], (int) $transaction->user_id, $bankInput, true, $categoryId);
        }
    }

    public function needsModel(array $attributes): bool
    {
        return $attributes['suggested_category_id'] === null && $attributes['ai_model'] === 'keyword-rules';
    }

    public function modelQueueEnabled(): bool
    {
        $driver = config('queue.connections.'.config('queue.default').'.driver');

        return config('rasin.categorizer') === 'gemini' && $this->gemini->configured()
            && in_array($driver, ['database', 'redis', 'sqs', 'beanstalkd'], true);
    }

    public function retry(User $user, int $id, string $revision): void
    {
        $transaction = $user->transactions()->with('pendingSuggestion')->findOrFail($id);
        abort_unless($this->modelQueueEnabled(), 503, 'AI suggestions are unavailable.');
        abort_unless(SuggestionProgress::eligible($transaction)
            && hash_equals(ReviewRevision::for($transaction), $revision), 409, 'This purchase changed. Refresh the review queue.');
        abort_if($this->gemini->sensitive($transaction->description)
            || $this->gemini->sensitive($transaction->merchant ?? ''), 422, 'Choose a category manually for this purchase.');

        $key = SuggestionProgress::key($user->id, $id);
        $lock = Cache::lock($key.':dispatch', 15);
        abort_unless($lock->get(), 409, 'A suggestion was already requested.');
        try {
            abort_if(SuggestionProgress::busy(SuggestionProgress::cachedState(Cache::get($key))), 409, 'A suggestion is already in progress.');
            Cache::put($key, ['state' => 'queued', 'since' => now()->timestamp], 600);
            try {
                Queue::pushOn('gemini', new SuggestWithGemini($id, $user->id, $revision));
            } catch (Throwable) {
                SuggestionProgress::record($user->id, [$id], 'unavailable');
                abort(503, 'The suggestion queue is unavailable. Please try again later.');
            }
        } finally {
            $lock->release();
        }
    }

    // Plaid calls per change and CSV passes a chunk of unmatched IDs.
    // The import can commit and open for review before any network call.
    public function queueUnmatched(array $transactionIds, int $userId, ?string $bankInput = null, bool $newPurchase = false, ?int $keywordCategory = null): void
    {
        if (! $transactionIds || ! $this->modelQueueEnabled()) {
            return;
        }

        DB::afterCommit(static function () use ($transactionIds, $userId, $bankInput, $newPurchase, $keywordCategory): void {
            try {
                $jobs = array_map(fn (int $id) => new SuggestWithGemini($id, $userId, bankInput: $bankInput, newPurchase: $newPurchase, keywordCategory: $keywordCategory), $transactionIds);
                SuggestionProgress::record($userId, $transactionIds, 'queued');
                Queue::bulk($jobs, '', 'gemini');
            } catch (Throwable) {
                SuggestionProgress::record($userId, $transactionIds, 'unavailable');
                Log::warning('Gemini queue unavailable. Unmatched transactions remain open for manual review.');
            }
        });
    }
}
