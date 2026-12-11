<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class BillingReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return ! $this->hasSession() || ! $this->session()->has('admin_impersonator_id');
    }

    public function rules(): array
    {
        return [];
    }
}
