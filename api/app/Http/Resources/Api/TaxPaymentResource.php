<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaxPaymentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'tax_year', 'amount_cents']) + ['paid_on' => $this->paid_on->toDateString()];
    }
}
