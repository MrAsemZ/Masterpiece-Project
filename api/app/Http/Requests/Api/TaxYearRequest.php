<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class TaxYearRequest extends FormRequest
{
    public function rules(): array
    {
        return ['year' => ['sometimes', 'integer', 'between:1000,9999']];
    }

    public function year(): int
    {
        return (int) $this->validated('year', now()->year);
    }
}
