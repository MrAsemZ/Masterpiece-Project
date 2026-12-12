<?php

namespace App\Http\Resources\Api;

use App\Services\Review\ConfidenceBand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $suggestion = $this->pendingSuggestion;

        return [
            'transaction' => TransactionResource::make($this->resource),
            'suggestion' => $suggestion ? [
                'id' => $suggestion->id,
                'category' => $suggestion->suggestedCategory?->only(['id', 'name']),
                'source' => $suggestion->source,
                'confidence' => $suggestion->confidence,
                'confidence_band' => ConfidenceBand::for($suggestion->confidence),
                'reason' => $suggestion->reason,
            ] : null,
        ];
    }
}
