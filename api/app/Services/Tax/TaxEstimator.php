<?php

namespace App\Services\Tax;

use App\Models\User;

interface TaxEstimator
{
    /** @return array{profile: array, payments: array, estimate: array|null, is_placeholder?: bool} */
    public function estimate(User $user, int $taxYear): array;
}
