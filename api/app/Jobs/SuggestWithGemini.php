<?php

namespace App\Jobs;

use App\Models\Category;
use App\Models\Transaction;
use App\Services\Categorization\GeminiCategorizer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SuggestWithGemini implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $transactionId, public int $userId) {}

    public function handle(GeminiCategorizer $categorizer): void
    {
        if (! $categorizer->enabled()) {
            return;
        }

        $snapshot = $this->unmatched();
        if ($snapshot === null) {
            return;
        }

        $answer = $categorizer->suggest($snapshot);
        if ($answer === null) {
            return;
        }

        // Reacquire locks in review order after the HTTP request, then compare the actual input.
        // A bank change or a customer decision while Gemini was working takes priority.
        DB::transaction(function () use ($categorizer, $snapshot, $answer): void {
            $current = $this->unmatched(lock: true);
            if (! $current || $current->pendingSuggestion->id !== $snapshot->pendingSuggestion->id
                || $categorizer->input($current) !== $categorizer->input($snapshot)) {
                return;
            }

            $active = Category::query()->whereKey($answer['suggested_category_id'])
                ->whereNull('user_id')->where('is_active', true)->sharedLock()->exists();
            if ($active) {
                $current->pendingSuggestion->update($answer);
            }
        });
    }

    private function unmatched(bool $lock = false): ?Transaction
    {
        $transaction = Transaction::query()->where('user_id', $this->userId)
            ->whereHas('user', fn ($user) => $user->customers()->whereNull('anonymized_at')->whereNull('suspended_at'))
            ->availableForReview()->whereNull('category_id')
            ->when($lock, fn ($query) => $query->lockForUpdate())->find($this->transactionId);
        if (! $transaction) {
            return null;
        }

        $suggestion = $transaction->pendingSuggestion()->when($lock, fn ($query) => $query->lockForUpdate())->first();
        if (! $suggestion || (int) $suggestion->user_id !== $this->userId || $suggestion->suggested_category_id !== null
            || $suggestion->source !== 'rule' || $suggestion->ai_model !== 'keyword-rules') {
            return null;
        }

        return $transaction->setRelation('pendingSuggestion', $suggestion);
    }
}
