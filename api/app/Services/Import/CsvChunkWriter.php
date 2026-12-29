<?php

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\Suggestion;
use App\Models\Transaction;
use App\Observers\AuditObserver;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\Review\PurchaseAutoApproval;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

class CsvChunkWriter
{
    public function __construct(
        private TransactionSuggestion $suggestions,
        private AuditObserver $audit,
        private PurchaseAutoApproval $automation,
    ) {}

    public function write(ImportBatch $batch, array $chunk, Collection $merchantCategories): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('CSV writes require the account-locked import transaction.');
        }

        $rows = [];
        foreach ($chunk as $hash => $row) {
            unset($row['line']);
            $rows[$hash] = new Transaction($row + [
                'user_id' => $batch->user_id, 'account_id' => $batch->account_id,
                'import_batch_id' => $batch->id, 'status' => 'pending',
            ]);
        }

        $transactions = $this->insert(
            Transaction::query()->where('user_id', $batch->user_id)->where('account_id', $batch->account_id)
                ->where('import_batch_id', $batch->id),
            'fingerprint', $rows,
        );

        $proposals = $unmatched = [];
        foreach ($transactions as $transaction) {
            $attributes = $this->suggestions->attributes($transaction, $merchantCategories, newPurchase: true);
            $proposals[$transaction->id] = new Suggestion($attributes + [
                'user_id' => $batch->user_id, 'transaction_id' => $transaction->id, 'status' => 'pending',
            ]);
            if ($this->suggestions->needsModel($attributes)) {
                $unmatched[] = $transaction->id;
            }
        }

        $suggestions = $this->insert(Suggestion::query()->where('user_id', $batch->user_id), 'transaction_id', $proposals);
        $created = [];
        foreach ($transactions as $transaction) {
            $created[] = $transaction;
            $created[] = $suggestions[$transaction->id];
        }
        $this->audit->createdMany($created);
        $this->automation->queueRecurring((int) $batch->user_id, $transactions);

        if ($unmatched !== []) {
            $this->suggestions->queueUnmatched($unmatched, (int) $batch->user_id, newPurchase: true);
        }
    }

    // Recover assigned IDs by scoped keys, keeping the exact attributes Eloquent would audit.
    // Other imports can allocate IDs in between, so we never guess the next one.
    private function insert(Builder $scope, string $key, array $models): array
    {
        $rows = [];
        foreach ($models as $index => $model) {
            $rows[$index] = $model->updateTimestamps()->getAttributes();
        }
        if (! $scope->insert(array_values($rows))) {
            throw new RuntimeException('The import records could not be written.');
        }
        $ids = $scope->whereIn($key, array_keys($rows))->toBase()->pluck('id', $key);

        $saved = [];
        foreach ($rows as $index => $attributes) {
            $id = $ids->get($index) ?? throw new LogicException('A new import record could not be identified.');
            $saved[$index] = $scope->getModel()->newFromBuilder($attributes + ['id' => (int) $id]);
        }

        return $saved;
    }
}
