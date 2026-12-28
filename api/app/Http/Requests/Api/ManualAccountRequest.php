<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ManualAccountRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'name' => [$creating ? 'required' : 'required_without:is_active', 'string', 'max:255'],
            'code' => $creating ? ['nullable', 'string', 'max:10', 'alpha_dash:ascii'] : ['missing'],
            'type' => $creating ? ['required', 'in:asset,liability,equity'] : ['missing'],
            'parent_account_id' => $creating ? ['sometimes', 'nullable', 'integer', 'min:1'] : ['missing'],
            'is_active' => $creating ? ['missing'] : ['sometimes', 'boolean'],
            'category_id' => ['missing'],
            'user_id' => ['missing'],
            'is_system' => ['missing'],
            'plaid_connection_id' => ['missing'],
        ];
    }
}
