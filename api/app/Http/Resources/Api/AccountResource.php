<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'code', 'name', 'type', 'category_id', 'is_system', 'is_active'])
            + ['can_import' => $this->resource->canImport()];
    }
}
