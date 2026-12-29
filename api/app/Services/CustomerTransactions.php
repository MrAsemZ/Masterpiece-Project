<?php

namespace App\Services;

use App\Models\Category;
use App\Models\PlaidConnection;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Categorization\SuggestionProgress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;

class CustomerTransactions
{
    public function page(User $user, array $filters): LengthAwarePaginator
    {
        $query = $user->transactions()->with([
            'category:id,name', 'pendingSuggestion.suggestedCategory:id,name',
            'automaticApproval' => fn ($audit) => $audit->where('user_id', $user->id),
        ])
            ->withOverlap()
            ->when(isset($filters['posting']),
                fn ($rows) => $rows->missingPosting(),
                fn ($rows) => $rows->where(fn ($q) => $q->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed')));
        foreach (['account_id' => 'accounts', 'import_batch_id' => 'importBatches'] as $filter => $relation) {
            if (isset($filters[$filter])) {
                $user->{$relation}()->findOrFail($filters[$filter]);
                $query->where($filter, $filters[$filter]);
            }
        }

        if (isset($filters['bank_connection_id'])) {
            $connection = PlaidConnection::query()->where('user_id', $user->id)->findOrFail($filters['bank_connection_id']);
            $query->where('plaid_connection_id', $connection->id);
        }
        if (isset($filters['bank_attention'])) {
            $query->where('bank_feed_state', 'needs_attention')->where('plaid_connection_id', $filters['bank_attention']);
        }
        if (isset($filters['ledger_account_id'])) {
            $account = $user->accounts()->findOrFail($filters['ledger_account_id']);
            $query->where('status', 'approved')->whereHas('journalEntries', fn ($entries) => $entries
                ->where('user_id', $user->id)
                ->whereHas('lines', fn ($lines) => $lines->where('account_id', $account->id)));
        }

        if (($category = $filters['category_id'] ?? null) === 'uncategorized') {
            $query->whereNull('category_id');
        } elseif ($category !== null) {
            Category::query()->visibleTo($user)->findOrFail($category);
            $query->where('category_id', $category);
        }

        if (isset($filters['q'])) {
            $pattern = '%'.addcslashes($filters['q'], '\\%_').'%';
            $query->where(fn ($search) => $search->where('description', 'like', $pattern)->orWhere('merchant', 'like', $pattern));
        }

        $page = $query->when(isset($filters['status']), fn ($rows) => $rows->where('status', $filters['status']))
            ->when(isset($filters['from']), fn ($rows) => $rows->where('transacted_at', '>=', $filters['from']))
            ->when(isset($filters['to']), fn ($rows) => $rows->where('transacted_at', '<=', $filters['to']))
            ->orderBy($filters['sort'] ?? 'transacted_at', $filters['direction'] ?? 'desc')
            ->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 25);
        SuggestionProgress::attach($page->getCollection());
        $this->attachPostedAccounts($page->getCollection(), $user);

        return $page;
    }

    // Read the unique counter account for an owned, two-line posting.
    // Historical links stay attached to the account that received the entry.
    private function attachPostedAccounts(Collection $transactions, User $user): void
    {
        $approved = $transactions->where('status', 'approved');
        $approved->load(['journalEntries' => fn ($entries) => $entries->where('user_id', $user->id)
            ->with(['lines.account' => fn ($accounts) => $accounts->where('user_id', $user->id)->select('id')])]);

        $transactions->each(function (Transaction $row) {
            $accountId = null;
            if ($row->relationLoaded('journalEntries') && $row->journalEntries->count() === 1) {
                $lines = $row->journalEntries->first()->lines;
                if ($lines->count() === 2 && $lines->every(fn ($line) => $line->account !== null)
                    && $lines->where('account_id', $row->account_id)->count() === 1) {
                    $accountId = $lines->firstWhere('account_id', '!=', $row->account_id)->account_id;
                }
            }
            $row->setAttribute('posted_account_id', $accountId);
        });
    }
}
