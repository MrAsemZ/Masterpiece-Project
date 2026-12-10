<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class StartSmsEnrollmentRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'regex:/\A\+[1-9][0-9]{7,14}\z/'],
            'current_password' => ['required', 'current_password:web'],
        ];
    }

    public function messages(): array
    {
        return ['phone.regex' => 'Enter a phone number with its country code, such as +12025550123.'];
    }
}
