<?php

namespace App\Services\Review;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use App\Services\Accounting\LedgerAccountResolver;
use App\Services\Accounting\LedgerIntegrityService;
use App\Services\Accounting\UnsupportedPosting;
use App\Services\Categorization\MerchantRules;
use App\Services\Categorization\SuggestionProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class CustomerReview
{
    public function __construct(
        private ApprovalPosting $posting,
        private LedgerAccountResolver $accounts,
        private LedgerIntegrityService $integrity,
        private MerchantRules $merchants,
        private VendorRefunds $refunds,
    ) {}

    public function page(User $user, array $filters): array
    {
        $pending = $user->transactions()->pendingFeed()->getQuery();
        if (isset($filters['from'], $filters['to'])) {
            $pending->whereDate('transacted_at', '>=', $filters['from'])->whereDate('transacted_at', '<=', $filters['to']);
        }
        if (isset($filters['account_id'])) {
            $account = $user->accounts()->findOrFail($filters['account_id']);
            $pending->where('account_id', $account->id);
        }
        $query = (clone $pending)->whereNull('review_resolution');

        $counts = [
            'pending' => (clone $query)->count(),
            'reconciliation' => (clone $pending)->where('review_resolution', 'reconciliation')->count(),
            'excluded' => (clone $pending)->whereIn('review_resolution', ['duplicate', 'matched', 'zero_amount'])->count(),
        ];
        foreach (['low', 'medium', 'high'] as $band) {
            $counts[$band] = $this->inBand(clone $query, $band)->count();
        }

        // Count actual suggestions before paging. Unclassified rule placeholders have no category.
        // A customer can find AI results even if the newest page has none.
        $sources = [];
        foreach (['ai', 'rule'] as $source) {
            $sources[$source] = $this->bySource(clone $query, $source)->count();
        }
        $sources['none'] = max(0, $counts['pending'] - $sources['ai'] - $sources['rule']);

        $updatedAt = (clone $query)->latest('updated_at')->value('updated_at');
        $resolution = $filters['resolution'] ?? null;
        if ($resolution !== null) {
            $states = $resolution === 'excluded' ? ['duplicate', 'matched', 'zero_amount'] : ['reconciliation'];
            $query = $pending->whereIn('review_resolution', $states);
        }
        if (isset($filters['confidence_band'])) {
            $query = $this->inBand($query, $filters['confidence_band']);
        }

        if (isset($filters['source'])) {
            $query = $this->bySource($query, $filters['source']);
        }

        $bulk = $filters['bulk_eligible'] ?? false;
        $merchant = isset($filters['merchant']) ? $this->merchants->normalize($filters['merchant']) : null;
        if ($bulk) {
            $query->whereNull('bank_feed_state')->where('amount_cents', '!=', 0)
                ->withoutOverlap()->whereDoesntHave('journalEntries')
                ->whereHas('pendingSuggestion', fn ($suggestion) => $suggestion->where('confidence', '>=', ConfidenceBand::HIGH)
                    ->whereColumn('suggestions.user_id', 'transactions.user_id'))
                ->where(fn ($choice) => $choice->whereHas('category', fn ($category) => $category->visibleTo($user)->where('is_active', true))
                    ->orWhere(fn ($suggested) => $suggested->whereNull('category_id')
                        ->whereHas('pendingSuggestion.suggestedCategory', fn ($category) => $category->visibleTo($user)->where('is_active', true))));
        } elseif ($merchant !== null) {
            $query->where('amount_cents', '<', 0)->whereNotNull('merchant')->whereNull('bank_feed_state')
                ->withoutOverlap()->whereDoesntHave('journalEntries')
                ->whereDoesntHave('pendingSuggestion', fn ($suggestion) => $suggestion->where('ai_model', 'manual-review'));
        } else {
            $query->withOverlap();
        }

        $query->with(['category', 'pendingSuggestion.suggestedCategory']);
        $perPage = (int) ($filters['per_page'] ?? 25);
        $number = (int) ($filters['page'] ?? 1);
        $page = $bulk || $merchant !== null
            ? $this->eligiblePage($query, $perPage, $number, $merchant)
            : $query->orderByDesc('id')->paginate($perPage, page: $number);
        SuggestionProgress::attach($page->getCollection());
        if (! $bulk && $merchant === null) {
            $matches = $user->transactions()->whereKey($page->getCollection()->pluck('possible_overlap')->filter()->unique()->values()->all())
                ->whereNull('review_resolution')->whereNull('bank_feed_state')
                ->select(['id', 'account_id', 'merchant', 'description', 'status'])
                ->withExists(['journalEntries as has_posting' => fn ($entries) => $entries->where('user_id', $user->id)])
                ->get()->keyBy('id');
            foreach ($page->getCollection() as $row) {
                $row->setRelation('reviewMatch', $matches->get($row->possible_overlap));
                if (in_array($row->review_resolution, [null, 'reconciliation'], true)) {
                    $row->refundReview = $this->refunds->review($row);
                }
                $category = $row->category ?? $row->pendingSuggestion?->suggestedCategory;
                if ($category && in_array($row->review_resolution, [null, 'reconciliation'], true)) {
                    $row->approvalBlocker = $this->postingBlocker($row, $category);
                }
            }
        }

        return [
            $page,
            $counts,
            $updatedAt?->toISOString(),
            $sources,
        ];
    }

    private function eligiblePage(Builder $query, int $perPage, int $page, ?string $merchant): LengthAwarePaginator
    {
        $items = [];
        $total = 0;
        $offset = ($page - 1) * $perPage;
        foreach ($query->lazyByIdDesc(100) as $row) {
            if ($merchant !== null) {
                if ($merchant === '' || $this->merchants->normalize($row->merchant) !== $merchant) {
                    continue;
                }
            } else {
                $category = $row->category ?? $row->pendingSuggestion?->suggestedCategory;
                if (! $category || $this->postingBlocker($row, $category) !== null) {
                    continue;
                }
            }
            if ($total >= $offset && count($items) < $perPage) {
                $items[] = $row;
            }
            $total++;
        }

        return new LengthAwarePaginator(new Collection($items), $total, $perPage, $page);
    }

    private function postingBlocker(Transaction $row, Category $category): ?string
    {
        try {
            $this->integrity->checkAmount($row->amount_cents);
            $this->accounts->resolve($row, $category);
        } catch (UnsupportedPosting $error) {
            return $error->errors()['category_id'][0];
        } catch (HttpExceptionInterface $error) {
            if ($error->getStatusCode() !== 409) {
                throw $error;
            }

            return $error->getMessage();
        } catch (ModelNotFoundException) {
            return 'The source account is unavailable.';
        }

        return null;
    }

    public function approve(User $user, int $id, int $categoryId, string $revision): Transaction
    {
        return DB::transaction(function () use ($user, $id, $categoryId, $revision): Transaction {
            $transaction = $this->lockedPending($user, $id, allowReconciliation: true);
            $category = $this->visibleCategory($user, $categoryId);

            $transaction->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()]);
            abort_unless(hash_equals(ReviewRevision::for($transaction), $revision), 409,
                'This transaction changed. Refresh your books and review it again.');

            return $this->approveTransaction($transaction, $category);
        });
    }

    public function changeCategory(User $user, int $id, int $categoryId, ?string $revision = null): Transaction
    {
        return DB::transaction(function () use ($user, $id, $categoryId, $revision): Transaction {
            $transaction = $this->lockedPending($user, $id, allowReconciliation: $revision !== null);
            $category = $this->visibleCategory($user, $categoryId);
            if ($revision !== null) {
                $transaction->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()]);
                abort_unless(hash_equals(ReviewRevision::for($transaction), $revision), 409,
                    'This transaction changed. Refresh the review queue.');
            }
            $transaction->update(['category_id' => $category->id]);

            return $transaction->setRelation('category', $category);
        });
    }

    public function categorizePurchases(User $user, array $ids, int $categoryId, array $expected, bool $approve = false): array
    {
        return DB::transaction(function () use ($user, $ids, $categoryId, $expected, $approve): array {
            $rows = $user->transactions()->withOverlap()->whereKey($ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($rows->count() === count($ids), 404);
            $category = Category::query()->visibleTo($user)->where('is_active', true)->sharedLock()->findOrFail($categoryId);
            abort_unless($category->kind === 'expense', 422, 'Choose an expense category for matching purchases.');
            $rows->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()])->loadExists('journalEntries');
            $merchant = $this->merchants->normalize($rows->first()->merchant ?? '');
            foreach ($rows as $row) {
                abort_unless($row->status === 'pending' && $row->review_resolution === null && $row->bank_feed_state === null
                    && ! $row->possible_overlap && ! $row->journal_entries_exists && $row->amount_cents < 0 && $merchant !== ''
                    && (! $approve || $row->pendingSuggestion?->ai_model !== 'manual-review')
                    && $this->merchants->normalize($row->merchant ?? '') === $merchant
                    && hash_equals(ReviewRevision::for($row), $expected[$row->id] ?? ''), 409,
                    'The selected purchases changed. Refresh the queue and select them again.');
                $blocker = $this->postingBlocker($row, $category);
                abort_if($blocker !== null, 422, $blocker);
            }
            foreach ($rows as $row) {
                if ($approve) {
                    $this->approveTransaction($row, $category);
                } else {
                    $row->update(['category_id' => $category->id]);
                }
            }

            return $rows->modelKeys();
        });
    }

    public function reject(User $user, int $id, int $suggestionId): Transaction
    {
        return DB::transaction(function () use ($user, $id, $suggestionId): Transaction {
            $transaction = $this->lockedPending($user, $id);
            $suggestion = $transaction->suggestions()->where('user_id', $user->id)->findOrFail($suggestionId);
            abort_unless($suggestion->status === 'pending', 409, 'This suggestion has already been reviewed.');
            $suggestion->update(['status' => 'rejected']);
            $transaction->update(['category_id' => null]);

            return $transaction->setRelation('category', null);
        });
    }

    public function bulkApprove(User $user, array $ids, int $threshold, array $expected): array
    {
        return DB::transaction(function () use ($user, $ids, $threshold, $expected): array {
            $transactions = $user->transactions()->withOverlap()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($transactions->count() === count($ids), 404);

            // Load only after locking the sources, then hold the selected categories through posting.
            // Compare the exact rows shown in the dialog before posting anything.
            $transactions->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()])
                ->loadExists('journalEntries');
            $categoryIds = $transactions->map(fn (Transaction $row) => $row->category_id ?? $row->pendingSuggestion?->suggested_category_id)
                ->filter()->unique()->values()->all();
            $categories = Category::query()->visibleTo($user)->where('is_active', true)->whereKey($categoryIds)
                ->orderBy('id')->sharedLock()->get()->keyBy('id');
            $approved = [];

            foreach ($ids as $id) {
                $transaction = $transactions->get($id);
                $suggestion = $transaction->pendingSuggestion;
                $categoryId = $transaction->category_id ?? $suggestion?->suggested_category_id;
                abort_if($transaction->possible_overlap || $transaction->status !== 'pending' || $transaction->review_resolution !== null
                    || $transaction->bank_feed_state !== null || $transaction->journal_entries_exists
                    || $transaction->amount_cents === 0 || $suggestion === null || $suggestion->confidence < $threshold
                    || $suggestion->user_id !== $user->id || $categoryId === null,
                    409, 'The approval list changed. Review the refreshed list before confirming.');

                $category = $categories->get($categoryId);
                abort_if($category === null || (int) ($expected[$id]['category_id'] ?? 0) !== (int) $categoryId
                    || ! hash_equals(ReviewRevision::for($transaction), $expected[$id]['revision'] ?? ''), 409,
                    'The approval list changed. Review the refreshed list before confirming.');
                $approved[$id] = $category;
            }

            foreach ($approved as $id => $category) {
                try {
                    $this->approveTransaction($transactions->get($id), $category);
                } catch (UnsupportedPosting $error) {
                    abort(409, $error->errors()['category_id'][0]);
                }
            }

            return ['approved_transaction_ids' => array_keys($approved), 'skipped_transaction_ids' => []];
        });
    }

    private function bySource($query, string $source)
    {
        $classified = fn ($suggestion) => $suggestion->whereNotNull('suggested_category_id')
            ->whereIn('source', ['ai', 'rule'])
            ->whereColumn('suggestions.user_id', 'transactions.user_id');

        return $source === 'none'
            ? $query->whereDoesntHave('pendingSuggestion', $classified)
            : $query->whereHas('pendingSuggestion', fn ($suggestion) => $classified($suggestion)->where('source', $source));
    }

    private function inBand($query, string $band)
    {
        return $query->whereHas('pendingSuggestion', fn ($suggestion) => match ($band) {
            'high' => $suggestion->where('confidence', '>=', ConfidenceBand::HIGH),
            'medium' => $suggestion->whereBetween('confidence', [ConfidenceBand::MEDIUM, ConfidenceBand::HIGH - 1]),
            'low' => $suggestion->where('confidence', '<', ConfidenceBand::MEDIUM),
        });
    }

    private function lockedPending(User $user, int $id, bool $allowReconciliation = false): Transaction
    {
        $transaction = $user->transactions()->lockForUpdate()->findOrFail($id);
        $resolutions = $allowReconciliation ? [null, 'reconciliation'] : [null];
        abort_unless($transaction->status === 'pending' && in_array($transaction->review_resolution, $resolutions, true)
            && $transaction->bank_feed_state !== 'removed', 409, 'This transaction is no longer available for review.');

        return $transaction;
    }

    private function visibleCategory(User $user, int $id): Category
    {
        return Category::query()->visibleTo($user)->where('is_active', true)->findOrFail($id);
    }

    // Keep suggestion, transaction, journal and observed audit writes in the caller's transaction.
    // A failed posting must leave the purchase pending with no partial history.
    private function approveTransaction(Transaction $transaction, Category $category): Transaction
    {
        abort_if($transaction->journal_entries_exists ?? $transaction->journalEntries()->exists(), 409,
            'A pending transaction already has a journal entry.');
        $transaction->update(['status' => 'approved', 'category_id' => $category->id, 'review_resolution' => null]);
        $transaction->setRelation('category', $category);
        $suggestion = $transaction->pendingSuggestion;
        abort_if($suggestion !== null && $suggestion->user_id !== $transaction->user_id, 409,
            'The suggestion does not belong to this transaction owner.');
        $suggestion?->update([
            'status' => 'approved', 'approved_category_id' => $category->id, 'approved_at' => now(),
        ]);
        $this->posting->post($transaction);

        return $transaction->unsetRelation('pendingSuggestion');
    }
}
