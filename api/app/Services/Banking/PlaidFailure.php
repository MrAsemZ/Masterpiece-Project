<?php

namespace App\Services\Banking;

use RuntimeException;

class PlaidFailure extends RuntimeException
{
    public function __construct(public readonly ?string $providerCode = null)
    {
        parent::__construct('Plaid could not complete the request.');
    }
}
