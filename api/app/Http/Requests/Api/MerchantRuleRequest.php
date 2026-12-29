<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class MerchantRuleRequest extends FormRequest
{
    public function rules(): array
    {
        $presence = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'merchant' => [$presence, 'required_without_all:category_id,enabled', 'string', 'max:255'],
            'category_id' => [$presence, 'integer', 'min:1'],
            'enabled' => $this->isMethod('PATCH') ? ['sometimes', 'boolean'] : ['missing'],
        ];
    }
}
