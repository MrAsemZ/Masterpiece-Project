<?php

namespace App\Http\Requests\Api;

use App\Models\SupportReport;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateSupportReportRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'reply_email' => ['required', 'string', 'email:rfc', 'max:254'],
            'page' => ['required', Rule::in(array_keys(SupportReport::PAGES))],
            'attempted_action' => ['present', 'nullable', 'string', 'max:200'],
            'description' => ['required', 'string', 'max:4000'],
            'context' => ['required', 'array:browser,width,height,version,captured_at,recent_error'],
            'context.browser' => ['required', Rule::in(['Chrome', 'Edge', 'Firefox', 'Safari', 'Opera', 'Other'])],
            'context.width' => ['required', 'integer', 'between:1,100000'],
            'context.height' => ['required', 'integer', 'between:1,100000'],
            'context.version' => ['required', 'string', 'regex:/\A[0-9]+\.[0-9]+\.[0-9]+\z/', 'max:30'],
            'context.captured_at' => ['required', 'date_format:Y-m-d\TH:i:s.v\Z'],
            'context.recent_error' => ['sometimes', 'array:action,status,request_id'],
            'context.recent_error.action' => ['required_with:context.recent_error', Rule::in(SupportReport::ERROR_ACTIONS)],
            'context.recent_error.status' => ['present_with:context.recent_error', 'nullable', 'integer', 'between:400,599'],
            'context.recent_error.request_id' => ['sometimes', 'uuid'],
        ];
    }
}
