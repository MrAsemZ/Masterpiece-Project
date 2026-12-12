<?php

namespace App\Http\Resources\Api;

use App\Models\TaxPayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return self::paymentData($this->resource);
    }

    public static function paymentData(TaxPayment $payment): array
    {
        return $payment->only(['id', 'tax_year', 'amount_cents']) + ['paid_on' => $payment->paid_on->toDateString()];
    }
}
