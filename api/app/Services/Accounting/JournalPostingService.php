<?php

namespace App\Services\Accounting;

use App\Models\Category;
use App\Models\Transaction;
use Illuminate\Support\Facades\DB;

class JournalPostingService
{
    public function __construct(
        private LedgerAccountResolver $accounts,
        private LedgerIntegrityService $integrity,
    ) {}

    // Serialize every writer on the source row, including retries within CustomerReview.
    // Two approvals of one purchase must never create two expenses.
    public function post(Transaction $transaction): void
    {
        DB::transaction(function () use ($transaction): void {
            $ownerId = $transaction->user_id;
            abort_if(auth()->check() && auth()->id() !== $ownerId, 404);
            $source = Transaction::query()->where('user_id', $ownerId)
                ->whereKey($transaction->id)->lockForUpdate()->firstOrFail();
            abort_unless($source->status === 'approved', 409, 'Only approved transactions can be posted.');
            $this->integrity->checkAmount($source->amount_cents);

            $category = Category::query()->where(fn ($query) => $query->whereNull('user_id')->orWhere('user_id', $ownerId))
                ->whereKey($source->category_id)->sharedLock()->firstOrFail();
            $entries = $source->journalEntries()->lockForUpdate()->limit(2)->get();
            if ($entries->isNotEmpty()) {
                $this->integrity->requireMatch($entries->count() === 1 && $entries->first()->user_id === $ownerId);
                $entry = $entries->first();
                $entry->setRelation('lines', $entry->lines()->sharedLock()->get());
                $accounts = $entry->user->accounts()->whereKey($entry->lines->pluck('account_id'))->get()->keyBy('id');
                $this->integrity->verify($source, $category, $entry, $accounts);

                return;
            }

            // Only the review operation that changed the status can initiate a posting.
            // An old approval with no entry needs a separately reviewed repair.
            abort_unless($transaction->wasChanged('status'), 409, 'Historical approvals require reconciliation.');
            abort_unless($category->is_active, 409, 'This category is no longer available.');
            [$bank, $counter] = $this->accounts->resolve($source, $category);
            $accounts = collect([$bank, $counter])->keyBy('id');
            $entry = $source->journalEntries()->create([
                'user_id' => $ownerId,
                'posted_at' => $source->transacted_at,
                'description' => $source->description,
            ]);

            // The importer already normalizes the sign. Credit the source on outflow.
            // Spending reduces cash in a bank or increases the debt on a card.
            $debit = max(0, $source->amount_cents);
            $credit = max(0, -$source->amount_cents);

            // Reverse the two sides on the counter-account to balance this entry.
            // A client deposit credits income, and a purchase debits the full expense.
            $entry->lines()->createMany([
                ['account_id' => $bank->id, 'debit_cents' => $debit, 'credit_cents' => $credit],
                ['account_id' => $counter->id, 'debit_cents' => $credit, 'credit_cents' => $debit],
            ]);
            $this->integrity->verify($source, $category, $entry->load('lines'), $accounts);
        });
    }
}
