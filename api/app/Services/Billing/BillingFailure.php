<?php

namespace App\Services\Billing;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class BillingFailure extends RuntimeException
{
    public function __construct(string $message = 'Billing is temporarily unavailable.', int $status = 503)
    {
        parent::__construct($message, $status);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], $this->getCode());
    }

    public function report(): bool
    {
        return true;
    }
}
