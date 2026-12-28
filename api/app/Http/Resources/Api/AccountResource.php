<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'code', 'name', 'type', 'category_id', 'parent_account_id', 'is_system', 'is_active'])
            + [
                'can_import' => $this->resource->canImport(),
                'can_manage' => $this->resource->isManual(),
                'origin' => match (true) {
                    $this->plaid_connection_id !== null => 'bank',
                    $this->category_id !== null => 'category',
                    $this->resource->isManual() => 'manual',
                    default => 'starter',
                },
            ];
    }
}
