<?php

namespace App\Http\Requests\Api;

use App\Services\Billing\BillingPlans;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BillingCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return ['plan' => ['required', Rule::in(array_keys(BillingPlans::OPTIONS))]];
    }
}
