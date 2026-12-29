<?php

namespace App\Services\Review;

use App\Jobs\ApplyPurchaseRules;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Rule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Accounting\UnsupportedPosting;
use App\Services\AuditLogger;
use App\Services\Categorization\MerchantRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class PurchaseAutoApproval
{
    public function __construct(
        private CustomerReview $review,
        private MerchantRules $merchants,
        private AuditLogger $audit,
    ) {}

    public function queueRecurring(int $ownerId, iterable $purchases): void
    {
        $rules = $this->activeRules($ownerId)->whereIn('conditions->auto_approval', ['exact', 'recurring'])->get();
        if ($rules->isEmpty()) {
            return;
        }
        $ids = [];
        foreach ($purchases as $purchase) {
            if ($rules->some(fn (Rule $rule) => $this->matchesRecurring($rule, $purchase))) {
                $ids[] = $purchase->id;
            }
        }
        foreach (array_chunk($ids, 50) as $chunk) {
            $this->queue($ownerId, $chunk);
        }
    }

    public function queueAfterAi(int $ownerId, int $purchaseId): void
    {
        if ($this->activeRules($ownerId)->exists()) {
            $this->queue($ownerId, [$purchaseId], afterAi: true);
        }
    }

    public function wantsAiConfirmation(Transaction $purchase, int $categoryId): bool
    {
        return $purchase->amount_cents < 0 && $purchase->bank_feed_state === null && $purchase->category_id === null
            && $this->activeRules($purchase->user_id)->where('category_id', $categoryId)
                ->whereIn('conditions->auto_approval', ['ai_category', 'meals'])->get()
                ->some(fn (Rule $rule) => $this->isFuturePurchase($rule, $purchase));
    }

    private function queue(int $ownerId, array $ids, bool $afterAi = false): void
    {
        DB::afterCommit(static function () use ($ownerId, $ids, $afterAi): void {
            try {
                ApplyPurchaseRules::dispatch($ownerId, $ids, $afterAi);
            } catch (Throwable) {
                Log::warning('Automatic approval could not run. Unapproved purchases remain in review.');
            }
        });
    }

    public function apply(int $ownerId, int $purchaseId, bool $afterAi): void
    {
        try {
            DB::transaction(function () use ($ownerId, $purchaseId, $afterAi): void {
                $owner = User::query()->customers()->whereNull('suspended_at')
                    ->whereNull('anonymized_at')->lockForUpdate()->find($ownerId);
                if (! $owner) {
                    return;
                }

                $purchase = $owner->transactions()->where('status', 'pending')->whereNull('category_id')
                    ->whereNull('bank_feed_state')->where('amount_cents', '<', 0)
                    ->lockForUpdate()->find($purchaseId);
                if (! $purchase) {
                    return;
                }
                $purchase->load(['pendingSuggestion' => fn ($query) => $query->lockForUpdate()]);
                if (! $purchase->pendingSuggestion || $this->hasBeenEdited($purchase) || $this->possibleDuplicate($owner, $purchase)) {
                    return;
                }

                $rules = $this->activeRules($ownerId)->get();
                $rule = $this->matchingRule($rules, $purchase, $afterAi);
                if (! $rule) {
                    return;
                }
                $category = Category::query()->visibleTo($owner)->where('is_active', true)
                    ->where('is_reviewed', true)->where('kind', 'expense')->sharedLock()->find($rule->category_id);
                if (! $category) {
                    return;
                }

                $approved = $this->review->approve($owner, $purchase->id, $category->id, ReviewRevision::for($purchase));
                $this->audit->log('transaction.auto_approved', $approved, afterValues: [
                    'rule_id' => $rule->id, 'kind' => $rule->conditions['auto_approval'],
                ], actor: 'system');
            }, attempts: 3);
        } catch (UnsupportedPosting) {
            // The normal approval rolled back. The customer can still review the purchase.
        }
    }

    private function activeRules(int $ownerId): Builder
    {
        return Rule::query()->where('user_id', $ownerId)->purchaseAutomation()->where('is_active', true);
    }

    private function matchingRule(Collection $rules, Transaction $purchase, bool $afterAi): ?Rule
    {
        $eligible = $rules->filter(fn (Rule $rule) => $this->isFuturePurchase($rule, $purchase));
        $recurring = $eligible->filter(fn (Rule $rule) => $this->matchesRecurring($rule, $purchase));
        if ($recurring->isNotEmpty()) {
            return $recurring->count() === 1 ? $recurring->first() : null;
        }
        $suggestion = $purchase->pendingSuggestion;
        if (! $afterAi || $suggestion->source !== 'ai') {
            return null;
        }

        return $eligible->first(fn (Rule $rule) =>
            in_array($rule->conditions['auto_approval'], ['ai_category', 'meals'], true)
            && (int) $rule->category_id === (int) $suggestion->suggested_category_id
            && $suggestion->confidence >= max(PurchaseRules::MINIMUM_AI_CONFIDENCE,
                $rule->conditions['minimum_confidence'] ?? PurchaseRules::DEFAULT_AI_CONFIDENCE));
    }

    private function isFuturePurchase(Rule $rule, Transaction $purchase): bool
    {
        $date = $rule->conditions['first_purchase_date'] ?? null;
        $watermark = $rule->conditions['after_transaction_id'] ?? null;

        return is_string($date) && is_int($watermark) && $purchase->id > $watermark
            && $purchase->transacted_at->toDateString() >= $date;
    }

    private function matchesRecurring(Rule $rule, Transaction $purchase): bool
    {
        $conditions = $rule->conditions;

        return in_array($conditions['auto_approval'], ['exact', 'recurring'], true) && $purchase->merchant
            && ($conditions['merchant_match'] ?? '') === $this->merchants->normalize($purchase->merchant)
            && $purchase->amount_cents === -($conditions['amount_cents'] ?? 0);
    }

    private function hasBeenEdited(Transaction $purchase): bool
    {
        return AuditLog::query()->where('user_id', $purchase->user_id)
            ->where('subject_type', $purchase->getMorphClass())->where('subject_id', $purchase->id)
            ->where('action', 'model.updated')->exists();
    }

    private function possibleDuplicate(User $owner, Transaction $purchase): bool
    {
        $merchant = $this->merchants->normalize($purchase->merchant ?? '');
        $description = $this->merchants->normalize($purchase->description);

        return $owner->transactions()->where('id', '!=', $purchase->id)
            ->whereDate('transacted_at', $purchase->transacted_at->toDateString())
            ->where('amount_cents', $purchase->amount_cents)
            ->where(fn ($rows) => $rows->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed'))
            ->cursor()->contains(fn (Transaction $other) =>
                $this->merchants->normalize($other->description) === $description
                || ($merchant !== '' && $this->merchants->normalize($other->merchant ?? '') === $merchant));
    }
}
