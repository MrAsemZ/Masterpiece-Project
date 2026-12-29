<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MerchantRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'category_id', 'is_active']) + [
            'merchant' => $this->conditions['merchant'],
            'category' => $this->whenLoaded('category', fn () => $this->category?->only(['id', 'name', 'is_active'])),
        ];
    }
}
