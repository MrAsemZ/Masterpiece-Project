<?php

namespace App\Services\Import;

use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Categorization\MerchantRules;
use App\Services\Review\PurchaseAutoApproval;
use App\Services\Review\VendorRefunds;
use App\Services\TransactionFingerprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class CustomerCsvImporter
{
    public function __construct(
        private CsvTransactionReader $reader,
        private CsvChunkWriter $writer,
        private MerchantRules $merchantRules,
        private PurchaseAutoApproval $automation,
        private VendorRefunds $refunds,
    ) {}

    public function import(User $customer, int $accountId, UploadedFile $file): ImportBatch
    {
        $customer->accounts()->importable()->findOrFail($accountId);
        [$rows, $issues] = $this->reader->read($file);
        $indexed = $this->fingerprintRows($rows);
        unset($rows);

        return DB::transaction(function () use ($customer, $accountId, $file, $indexed, $issues): ImportBatch {
            $customer = User::query()->lockForUpdate()->findOrFail($customer->id);
            $account = $customer->accounts()->importable()->lockForUpdate()->findOrFail($accountId);
            $existing = [];

            foreach (array_chunk(array_keys($indexed), 500) as $fingerprints) {
                $recorded = $customer->transactions()->whereIn('fingerprint', $fingerprints)
                    ->where(fn ($rows) => $rows->where('account_id', $accountId)
                        ->orWhereHas('importBatch', fn ($batches) => $batches->where('account_id', $accountId)));
                foreach ($recorded->pluck('fingerprint') as $hash) {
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
                'errors' => $issues ?: null,
            ]);

            $merchantCategories = $new === [] ? collect() : $this->merchantRules->categoriesFor($customer);
            foreach (array_chunk($new, 250, true) as $chunk) {
                $this->writer->write($batch, $chunk, $merchantCategories);
            }
            if ($new !== []) {
                $transactions = $customer->transactions()->where('import_batch_id', $batch->id);
                $this->automation->applyExactPurchases($customer->id, (clone $transactions)->where('amount_cents', '<', 0)->lazyById(250));
                $this->refunds->applyNew($customer, $transactions->where('amount_cents', '>', 0)->lazyById(250));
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
            $hash = $index === 0 ? $base : TransactionFingerprint::make($row['transacted_at'], $row['description'], $row['amount_cents'], $index);
            $indexed[$hash] = $row + ['fingerprint' => $hash, 'occurrence_index' => $index];
        }

        return $indexed;
    }
}
