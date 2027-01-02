<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Billing\PaidAccess;
use App\Services\Categorization\GeminiCategorizer;
use App\Services\Categorization\SuggestionProgress;
use App\Services\Review\ReviewRevision;
use App\Services\Review\PurchaseAutoApproval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SuggestWithGemini implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [15, 60];

    public ?string $revision = null;

    public ?string $bankInput = null;
    public bool $newPurchase = false;
    public ?int $keywordCategory = null;

    public function __construct(
        public int $transactionId,
        public int $userId,
        ?string $revision = null,
        ?string $bankInput = null,
        bool $newPurchase = false,
        ?int $keywordCategory = null,
    ) {
        $this->revision = $revision;
        $this->bankInput = $bankInput;
        $this->newPurchase = $newPurchase;
        $this->keywordCategory = $keywordCategory;
    }

    public function handle(GeminiCategorizer $categorizer): void
    {
        $access = app(PaidAccess::class);
        if (! $access->allows($this->userId)) {
            SuggestionProgress::record($this->userId, [$this->transactionId], 'manual');

            return;
        }
        if (! $categorizer->enabled()) {
            SuggestionProgress::record($this->userId, [$this->transactionId], 'unavailable');

            return;
        }

        $snapshot = $this->unmatched();
        if ($snapshot === null || ($this->bankInput !== null && ! hash_equals($this->bankInput, ReviewRevision::bankInput($snapshot)))
            || ($this->revision !== null && ! hash_equals($this->revision, ReviewRevision::for($snapshot)))) {
            return;
        }
        if ($this->keywordCategory !== null && ! app(PurchaseAutoApproval::class)->wantsAiConfirmation($snapshot, $this->keywordCategory)) {
            SuggestionProgress::record($this->userId, [$this->transactionId], 'manual');

            return;
        }

        SuggestionProgress::record($this->userId, [$this->transactionId], 'running');
        $answer = $categorizer->suggest($snapshot);
        if (! $access->allows($this->userId)) {
            SuggestionProgress::record($this->userId, [$this->transactionId], 'manual');

            return;
        }
        if ($answer !== null && $this->keywordCategory !== null && (int) $answer['suggested_category_id'] !== $this->keywordCategory) {
            SuggestionProgress::record($this->userId, [$this->transactionId], 'no_match');

            return;
        }
        if ($answer === null) {
            $current = $this->unmatched();
            if (! $current || ! hash_equals(ReviewRevision::for($snapshot), ReviewRevision::for($current))) {
                return;
            }
            $state = $categorizer->outcome();
            if ($state === 'transient' && $this->job && $this->attempts() < $this->tries) {
                SuggestionProgress::record($this->userId, [$this->transactionId], 'retrying');
                $this->release($this->backoff[$this->attempts() - 1]);

                return;
            }
            SuggestionProgress::record($this->userId, [$this->transactionId], $state === 'transient' ? 'unavailable' : $state);

            return;
        }

        // Reacquire locks in review order after the HTTP request, then compare the actual input.
        // A bank change or a customer decision while Gemini was working takes priority.
        DB::transaction(function () use ($categorizer, $snapshot, $answer, $access): void {
            if ($this->newPurchase) {
                User::query()->whereKey($this->userId)->lockForUpdate()->first();
            }
            $current = $this->unmatched(lock: true);
            if (! $current || $current->pendingSuggestion->id !== $snapshot->pendingSuggestion->id
                || $categorizer->input($current) !== $categorizer->input($snapshot)) {
                return;
            }

            $active = Category::query()->whereKey($answer['suggested_category_id'])
                ->whereNull('user_id')->where('is_active', true)->sharedLock()->exists();
            if (! $active) {
                SuggestionProgress::record($this->userId, [$this->transactionId], 'manual');

                return;
            }
            $current->pendingSuggestion->update($answer);
            if ($this->newPurchase && $access->allows($this->userId)) {
                app(PurchaseAutoApproval::class)->apply($this->userId, $this->transactionId, afterAi: true);
            }
        }, attempts: 3);
    }

    public function failed(?\Throwable $exception): void
    {
        SuggestionProgress::record($this->userId, [$this->transactionId], 'unavailable');
    }

    private function unmatched(bool $lock = false): ?Transaction
    {
        $transaction = Transaction::query()->where('user_id', $this->userId)
            ->whereHas('user', fn ($user) => $user->customers()->whereNull('anonymized_at')->whereNull('suspended_at'))
            ->inReviewQueue()->whereNull('category_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($this->transactionId);
        if (! $transaction) {
            return null;
        }

        $suggestion = $transaction->pendingSuggestion()->when($lock, fn ($query) => $query->lockForUpdate())->first();
        $suggestedCategory = $suggestion?->suggested_category_id;
        if (! $suggestion || (int) $suggestion->user_id !== $this->userId
            || ($suggestedCategory === null ? null : (int) $suggestedCategory) !== $this->keywordCategory
            || $suggestion->source !== 'rule' || ($suggestion->ai_model !== 'keyword-rules'
                && ! ($this->newPurchase && $this->keywordCategory !== null && $suggestion->ai_model === 'merchant-rules'))) {
            return null;
        }

        return $transaction->setRelation('pendingSuggestion', $suggestion);
    }
}
