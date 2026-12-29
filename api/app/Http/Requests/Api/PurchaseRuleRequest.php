<?php

namespace App\Http\Requests\Api;

use App\Services\Review\PurchaseRules;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseRuleRequest extends FormRequest
{
    public function rules(): array
    {
        if ($this->isMethod('PATCH') && ! $this->has('kind')) {
            return ['enabled' => ['required', 'boolean']];
        }

        return [
            'kind' => ['required', 'in:ai_category,exact,meals,recurring'],
            'merchant' => ['required_if:kind,exact,recurring', 'prohibited_unless:kind,exact,recurring', 'string', 'max:255'],
            'amount_cents' => ['required_if:kind,exact,recurring', 'prohibited_unless:kind,exact,recurring', 'integer', 'between:1,100000000000000'],
            'category_id' => ['required_if:kind,ai_category,exact,recurring', 'prohibited_unless:kind,ai_category,exact,recurring', 'integer', 'min:1'],
            'minimum_confidence' => ['required_if:kind,ai_category', 'prohibited_unless:kind,ai_category', 'integer',
                'between:'.PurchaseRules::MINIMUM_AI_CONFIDENCE.',100'],
            'enabled' => ['missing'],
        ];
    }
}
