<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AccountParentRequest extends FormRequest
{
    public function rules(): array
    {
        return ['parent_account_id' => ['present', 'nullable', 'integer', 'min:1']];
    }

    public function parentId(): ?int
    {
        $id = $this->validated('parent_account_id');

        return $id === null ? null : (int) $id;
    }
}
