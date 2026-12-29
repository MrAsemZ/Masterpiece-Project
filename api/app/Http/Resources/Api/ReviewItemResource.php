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
            'transaction' => TransactionResource::make($this->resource),
            'suggestion' => $this->pendingSuggestion ? SuggestionResource::make($this->pendingSuggestion) : null,
            'suggestion_state' => SuggestionProgress::state($this->resource),
            'can_request_suggestion' => SuggestionProgress::eligible($this->resource)
                && $this->resource->suggestionProgress !== 'manual'
                && ! SuggestionProgress::busy($this->resource->suggestionProgress),
        ];
    }
}
