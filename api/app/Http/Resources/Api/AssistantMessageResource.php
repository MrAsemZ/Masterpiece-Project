<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssistantMessageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'role', 'content']) + [
            'created_at' => $this->created_at->toISOString(),
            'provider' => $this->role === 'assistant' ? ($this->ai_model ? 'gemini' : 'demo') : null,
            'source' => $this->metadata['source'] ?? null,
        ];
    }
}
