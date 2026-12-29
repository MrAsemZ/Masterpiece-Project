<?php

namespace App\Http\Requests\Admin;

use App\Models\SupportReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupportReportRequest extends FormRequest
{
    public function rules(): array
    {
        $status = Rule::in(SupportReport::STATUSES);

        return $this->isMethod('PATCH')
            ? ['status' => ['required', $status]]
            : ['status' => ['sometimes', $status], 'page' => ['sometimes', 'integer', 'min:1']];
    }
}
