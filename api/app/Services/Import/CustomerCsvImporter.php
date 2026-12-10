<?php

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Categorization\MerchantRules;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\TransactionFingerprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CustomerCsvImporter
{
    public function __construct(
        private CsvTransactionReader $reader,
        private TransactionSuggestion $suggestions,
        private MerchantRules $merchantRules,
    ) {}

    public function import(User $customer, int $accountId, UploadedFile $file): ImportBatch
    {
        $customer->accounts()->importable()->findOrFail($accountId);
        [$rows, $issues] = $this->reader->read($file);

        return DB::transaction(function () use ($customer, $accountId, $file, $rows, $issues): ImportBatch {
            $account = $customer->accounts()->importable()->lockForUpdate()->findOrFail($accountId);
            $indexed = $this->fingerprintRows($rows);
            $existing = [];

            foreach (array_chunk(array_keys($indexed), 500) as $fingerprints) {
                foreach ($customer->transactions()->where('account_id', $accountId)->whereIn('fingerprint', $fingerprints)->pluck('fingerprint') as $hash) {
                    $existing[$hash] = true;
                }
            }

            $new = array_diff_key($indexed, $existing);
            foreach (array_intersect_key($indexed, $existing) as $row) {
                $issues[] = ['line' => $row['line'], 'description' => $row['description'], 'reason' => 'Duplicate transaction.'];
            }
            usort($issues, fn ($left, $right) => $left['line'] <=> $right['line']);

            $batch = $customer->importBatches()->create([
                'account_id' => $account->id,
                'original_filename' => mb_substr($file->getClientOriginalName(), 0, 255),
                'status' => 'completed',
                'total_rows' => count($new) + count($issues),
                'imported_rows' => count($new),
                'skipped_rows' => count($issues),
                'errors' => $issues,
            ]);

            $merchantCategories = $new === [] ? collect() : $this->merchantRules->categoriesFor($customer);
            foreach ($new as $row) {
                unset($row['line']);
                $transaction = $batch->transactions()->create($row + [
                    'user_id' => $customer->id, 'account_id' => $accountId, 'status' => 'pending',
                ]);
                $suggestion = $this->suggestions->attributes($transaction, $merchantCategories);
                $transaction->suggestions()->create($suggestion + [
                    'user_id' => $customer->id, 'status' => 'pending',
                ]);
            }

            return $batch;
        });
    }

    private function fingerprintRows(array $rows): array
    {
        $indexed = $occurrences = [];
        foreach ($rows as $row) {
            $base = TransactionFingerprint::make($row['transacted_at'], $row['description'], $row['amount_cents'], 0);
            $index = $occurrences[$base] ?? 0;
            $occurrences[$base] = $index + 1;
            $hash = TransactionFingerprint::make($row['transacted_at'], $row['description'], $row['amount_cents'], $index);
            $indexed[$hash] = $row + ['fingerprint' => $hash, 'occurrence_index' => $index];
        }

        return $indexed;
    }
}
