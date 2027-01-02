<?php

namespace App\Http\Resources\Api;

use App\Services\Categorization\SuggestionProgress;
use App\Services\Review\ReviewRevision;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'possible_overlap' => (bool) $this->possible_overlap,
            'revision' => ReviewRevision::for($this->resource),
            'approval_blocker' => $this->resource->approvalBlocker,
            'refund_review' => $this->when($this->resource->refundReview !== null, fn () => $this->resource->refundReview),
            'can_change_source' => in_array($this->review_resolution, [null, 'reconciliation'], true) && $this->import_batch_id !== null
                && $this->plaid_connection_id === null && $this->plaid_transaction_id === null && $this->bank_feed_state === null,
            'duplicate_match' => $this->relationLoaded('reviewMatch') ? $this->reviewMatch?->only([
                'id', 'account_id', 'merchant', 'description', 'status', 'has_posting',
            ]) : null,
            'transaction' => TransactionResource::make($this->resource),
            'suggestion' => $this->pendingSuggestion ? SuggestionResource::make($this->pendingSuggestion) : null,
            'suggestion_state' => SuggestionProgress::state($this->resource),
            'can_request_suggestion' => SuggestionProgress::eligible($this->resource)
                && $this->resource->suggestionProgress !== 'manual'
                && ! SuggestionProgress::busy($this->resource->suggestionProgress),
        ];
    }
}
