<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'name', 'kind', 'created_by', 'is_reviewed', 'deductible_percentage']) + [
            'record_account_id' => $this->whenHas('record_account_id'),
        ];
    }
}
