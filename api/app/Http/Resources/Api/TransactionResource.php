<?php

namespace App\Http\Resources\Api;

use App\Services\Categorization\SuggestionProgress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $history = $this->resource->relationLoaded('pendingSuggestion') && $this->status === 'pending'
            && array_key_exists('possible_overlap', $this->resource->getAttributes());

        $inspection = $request->query('posting') === 'missing';
        $automaticApproval = $this->relationLoaded('automaticApproval') ? $this->automaticApproval : null;

        return $this->resource->only(['id', 'account_id', 'description', 'merchant', 'amount_cents', 'category_id', 'status']) + [
            'needs_attention' => $this->bank_feed_state === 'needs_attention',
            'review_resolution' => $this->review_resolution,
            'duplicate_of_transaction_id' => $this->duplicate_of_transaction_id,
            'transacted_at' => $this->transacted_at->toDateString(),
            'category' => $this->category?->only(['id', 'name']),
            'posted_account_id' => $this->whenHas('posted_account_id'),
            'refund_of_transaction_id' => $this->when($this->refund_of_transaction_id !== null, fn () => $this->refund_of_transaction_id),
        ] + ($automaticApproval ? ['auto_approval' => $automaticApproval->after_values] : [])
            + ($inspection ? ['removed' => $this->bank_feed_state === 'removed'] : []) + ($history ? [
            'possible_overlap' => (bool) $this->possible_overlap,
            'suggestion_state' => SuggestionProgress::state($this->resource),
            'suggestion' => $this->pendingSuggestion ? SuggestionResource::make($this->pendingSuggestion) : null,
        ] : []);
    }
}
