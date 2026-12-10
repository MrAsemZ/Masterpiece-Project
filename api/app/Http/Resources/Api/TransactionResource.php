<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'account_id', 'description', 'merchant', 'amount_cents', 'category_id', 'status']) + [
            'transacted_at' => $this->transacted_at->toDateString(),
            'category' => $this->category?->only(['id', 'name']),
        ];
    }
}
