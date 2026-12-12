<?php

namespace App\Services\Categorization;

use App\Jobs\SuggestWithGemini;
use App\Models\Transaction;
use App\Services\Gemini\GeminiClient;
use Illuminate\Support\Collection;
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
    ) {}

    public function attributes(Transaction $transaction, Collection $merchantCategories): array
    {
        $match = $this->rules->normalize($transaction->merchant ?? $transaction->description);
        $categoryId = $merchantCategories->get($match);

        if ($categoryId !== null) {
            return [
                'suggested_category_id' => $categoryId,
                'confidence' => 100,
                'reason' => 'Matched your merchant rule.',
                'source' => 'rule',
                'ai_model' => 'merchant-rules',
            ];
        }

        $result = $this->categorizer->suggest($transaction->description, $transaction->merchant, $transaction->amount_cents);
        if ($this->needsModel($result) && $transaction->plaid_connection_id !== null) {
            $this->queueUnmatched([$transaction->id], (int) $transaction->user_id);
        }

        return $result;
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

    // Plaid calls per change and CSV passes a chunk of unmatched IDs.
    // The import can commit and open for review before any network call.
    public function queueUnmatched(array $transactionIds, int $userId): void
    {
        if (! $transactionIds || ! $this->modelQueueEnabled()) {
            return;
        }

        DB::afterCommit(static function () use ($transactionIds, $userId): void {
            try {
                $jobs = array_map(fn (int $id) => new SuggestWithGemini($id, $userId), $transactionIds);
                Queue::bulk($jobs, '', 'gemini');
            } catch (Throwable) {
                Log::warning('Gemini queue unavailable. Unmatched transactions remain open for manual review.');
            }
        });
    }
}
