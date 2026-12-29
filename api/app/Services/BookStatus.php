<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class BookStatus
{
    public const ISSUES = ['missing', 'multiple', 'unmatched', 'line_count_errors', 'bank_changes'];

    // Count structural exceptions without changing entries or deriving financial totals.
    // Customers can see what needs attention even if the verified report cannot run.
    public function for(User $user, bool $cumulative, ?string $issue = null, int $page = 1): array
    {
        $today = today('UTC');
        $from = $cumulative ? '1000-01-01' : $today->copy()->startOfYear()->toDateString();
        $through = $today->toDateString();

        return DB::transaction(function () use ($user, $from, $through, $issue, $page) {
            $approved = $user->transactions()->where('status', 'approved')
                ->whereBetween('transacted_at', [$from, $through]);
            $entries = $user->journalEntries()->whereBetween('posted_at', [$from, $through]);

            $checks = [
                'missing' => (clone $approved)->missingPosting(),
                'multiple' => (clone $approved)->whereHas('journalEntries',
                    fn ($q) => $q->where('user_id', $user->id), '>', 1),
                'unmatched' => (clone $entries)->whereDoesntHave('transaction', fn ($q) => $q
                    ->where('user_id', $user->id)->where('status', 'approved')
                    ->whereColumn('transactions.transacted_at', 'journal_entries.posted_at')),
                'line_count_errors' => (clone $entries)->has('lines', '!=', 2),
                'bank_changes' => (clone $approved)->where('bank_feed_state', 'needs_attention'),
            ];

            $period = compact('from', 'through');
            if ($issue === null) {
                return $period + array_map(fn ($query) => $query->count(), $checks);
            }

            // Use the same scoped query for each count and its references.
            // An unmatched entry must never reveal the linked customer's transaction.
            $entry = in_array($issue, ['unmatched', 'line_count_errors'], true);
            $columns = $entry ? ['id', 'posted_at'] : [
                'id', 'transacted_at', 'plaid_connection_id', 'import_batch_id', 'category_id', 'bank_feed_state',
            ];
            $records = $checks[$issue]->orderByDesc($entry ? 'posted_at' : 'transacted_at')
                ->orderByDesc('id')->paginate(10, $columns, 'page', $page);

            return $period + [
                'issue' => $issue,
                'total' => $records->total(),
                'current_page' => $records->currentPage(),
                'last_page' => $records->lastPage(),
                'data' => $records->items(),
            ];
        });
    }
}
