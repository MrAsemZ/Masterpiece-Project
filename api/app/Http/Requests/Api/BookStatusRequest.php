<?php

namespace App\Http\Requests\Api;

use App\Services\BookStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BookStatusRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'scope' => ['required', 'in:year,all'],
            'issue' => ['sometimes', 'string', Rule::in(BookStatus::ISSUES)],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
        ];
    }
}
