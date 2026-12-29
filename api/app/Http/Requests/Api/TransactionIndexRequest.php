<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TransactionIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'q' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', Rule::in(['pending', 'approved'])],
            'category_id' => ['sometimes', 'regex:/^(?:[1-9][0-9]*|uncategorized)$/D'],
            'posting' => ['sometimes', 'in:missing'],
            'ledger_account_id' => ['sometimes', 'integer', 'min:1'],
            'bank_attention' => ['sometimes', 'integer', 'min:1'],
            'bank_connection_id' => ['sometimes', 'integer', 'min:1'],
            'account_id' => ['sometimes', 'integer', 'min:1'],
            'import_batch_id' => ['sometimes', 'integer', 'min:1'],
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', Rule::when($this->filled('from'), 'after_or_equal:from')],
            'sort' => ['sometimes', Rule::in(['transacted_at', 'amount_cents', 'description'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
