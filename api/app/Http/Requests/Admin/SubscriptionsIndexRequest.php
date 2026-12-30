<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class SubscriptionsIndexRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'month' => ['sometimes', 'required', 'date_format:Y-m', 'after_or_equal:1000-01', 'before_or_equal:'.now('UTC')->format('Y-m')],
            'page' => ['sometimes', 'required', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function monthStart(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $this->validated('month', now('UTC')->format('Y-m')), 'UTC');
    }
}
