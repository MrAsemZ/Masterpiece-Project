<?php

namespace App\Http\Resources\Api;

use App\Services\Review\ConfidenceBand;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SuggestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category' => $this->suggestedCategory?->only(['id', 'name']),
            'source' => $this->source,
            'origin' => match (true) {
                $this->source === 'ai' => 'ai',
                $this->ai_model === 'merchant-rules' => 'saved_merchant',
                $this->ai_model === 'keyword-rules' => 'built_in',
                default => null,
            },
            'confidence' => $this->confidence,
            'confidence_band' => ConfidenceBand::for($this->confidence),
            'reason' => $this->reason,
        ];
    }
}
