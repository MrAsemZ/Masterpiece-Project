<?php

namespace App\Http\Resources\Api;

use App\Services\Review\PurchaseRules;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseRuleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $conditions = $this->conditions;
        $kind = $conditions['auto_approval'];

        return [
            'id' => $this->id,
            'kind' => $kind,
            'enabled' => $this->is_active,
            'category' => $this->category?->only(['id', 'name']),
            'merchant' => $conditions['merchant'] ?? null,
            'amount_cents' => $conditions['amount_cents'] ?? null,
            'minimum_confidence' => in_array($kind, ['ai_category', 'meals'], true)
                ? ($conditions['minimum_confidence'] ?? PurchaseRules::DEFAULT_AI_CONFIDENCE) : null,
            'first_purchase_date' => $this->is_active ? ($conditions['first_purchase_date'] ?? null) : null,
        ];
    }
}
