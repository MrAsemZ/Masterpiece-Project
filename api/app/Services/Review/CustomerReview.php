<?php

namespace App\Services\Review;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\ApprovalPosting;
use Illuminate\Support\Facades\DB;

class CustomerReview
{
    public function __construct(private ApprovalPosting $posting) {}

    public function page(User $user, array $filters): array
    {
        $query = $user->transactions()->availableForReview();
        $counts = ['pending' => (clone $query)->count()];
        foreach (['low', 'medium', 'high'] as $band) {
            $counts[$band] = $this->inBand(clone $query, $band)->count();
        }

        $updatedAt = (clone $query)->latest('updated_at')->value('updated_at');
        if (isset($filters['confidence_band'])) {
            $query = $this->inBand($query, $filters['confidence_band']);
        }

        return [
            $query->with(['category:id,name', 'pendingSuggestion.suggestedCategory:id,name'])
                ->orderByDesc('id')->paginate($filters['per_page'] ?? 25),
            $counts,
            $updatedAt?->toISOString(),
        ];
    }

    public function approve(User $user, int $id, int $categoryId): Transaction
    {
        return DB::transaction(function () use ($user, $id, $categoryId): Transaction {
            $transaction = $this->lockedPending($user, $id);
            $category = $this->visibleCategory($user, $categoryId);

            return $this->approveTransaction($transaction, $category);
        });
    }

    public function changeCategory(User $user, int $id, int $categoryId): Transaction
    {
        return DB::transaction(function () use ($user, $id, $categoryId): Transaction {
            $transaction = $this->lockedPending($user, $id);
            $category = $this->visibleCategory($user, $categoryId);
            $transaction->update(['category_id' => $category->id]);

            return $transaction->setRelation('category', $category);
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

    public function bulkApprove(User $user, array $ids, int $threshold): array
    {
        return DB::transaction(function () use ($user, $ids, $threshold): array {
            $transactions = $user->transactions()->whereKey($ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            abort_unless($transactions->count() === count($ids), 404);
            $approved = $skipped = [];

            foreach ($ids as $id) {
                $transaction = $transactions->get($id);
                $suggestion = $transaction->pendingSuggestion()->first();
                $categoryId = $transaction->category_id ?? $suggestion?->suggested_category_id;
                if ($transaction->status !== 'pending' || $transaction->bank_feed_state === 'removed' || $suggestion === null || $suggestion->confidence < $threshold || $categoryId === null) {
                    $skipped[] = $id;
                    continue;
                }

                $category = Category::query()->visibleTo($user)->where('is_active', true)->find($categoryId);
                if ($category === null) {
                    $skipped[] = $id;
                    continue;
                }

                $this->approveTransaction($transaction, $category);
                $approved[] = $id;
            }

            return ['approved_transaction_ids' => $approved, 'skipped_transaction_ids' => $skipped];
        });
    }

    private function inBand($query, string $band)
    {
        return $query->whereHas('pendingSuggestion', fn ($suggestion) => match ($band) {
            'high' => $suggestion->where('confidence', '>=', ConfidenceBand::HIGH),
            'medium' => $suggestion->whereBetween('confidence', [ConfidenceBand::MEDIUM, ConfidenceBand::HIGH - 1]),
            'low' => $suggestion->where('confidence', '<', ConfidenceBand::MEDIUM),
        });
    }

    private function lockedPending(User $user, int $id): Transaction
    {
        $transaction = $user->transactions()->lockForUpdate()->findOrFail($id);
        abort_unless($transaction->status === 'pending' && $transaction->bank_feed_state !== 'removed', 409, 'This transaction is no longer available for review.');

        return $transaction;
    }

    private function visibleCategory(User $user, int $id): Category
    {
        return Category::query()->visibleTo($user)->where('is_active', true)->findOrFail($id);
    }

    private function approveTransaction(Transaction $transaction, Category $category): Transaction
    {
        $transaction->update(['status' => 'approved', 'category_id' => $category->id]);
        $transaction->setRelation('category', $category);
        $suggestion = $transaction->pendingSuggestion()->first();
        $suggestion?->update([
            'status' => 'approved', 'approved_category_id' => $category->id, 'approved_at' => now(),
        ]);
        $this->posting->post($transaction);

        return $transaction;
    }
}
