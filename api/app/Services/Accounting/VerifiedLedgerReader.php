<?php

namespace App\Services\Accounting;

use App\Models\User;
use Generator;
use Illuminate\Support\Collection;

class VerifiedLedgerReader
{
    public function __construct(private LedgerIntegrityService $integrity) {}

    // Verify both journal coverage and the source of every eligible entry.
    // A report or estimate can only count money that has a complete posting.
    public function entries(User $user, string $from, string $through, Collection $accounts): Generator
    {
        $badEntry = $user->journalEntries()->whereBetween('posted_at', [$from, $through])
            ->whereDoesntHave('transaction', fn ($query) => $query->where('user_id', $user->id)
                ->where('status', 'approved')->whereColumn('transactions.transacted_at', 'journal_entries.posted_at'))
            ->exists();
        $this->integrity->requireMatch(! $badEntry);

        $transactions = $user->transactions()->where('status', 'approved')
            ->whereBetween('transacted_at', [$from, $through])
            ->with([
                'category' => fn ($query) => $query->visibleTo($user),
                'journalEntries' => fn ($query) => $query->where('user_id', $user->id)->with('lines'),
            ])->lazyById(400);

        foreach ($transactions as $transaction) {
            $this->integrity->requireMatch($transaction->journalEntries->count() === 1);
            $entry = $transaction->journalEntries->first();
            $this->integrity->verify($transaction, $transaction->category, $entry, $accounts);

            yield [$entry, $transaction->category];
        }
    }
}
