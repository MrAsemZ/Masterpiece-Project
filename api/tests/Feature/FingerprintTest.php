<?php

namespace Tests\Feature;

use App\Services\TransactionFingerprint;
use PHPUnit\Framework\TestCase;

class FingerprintTest extends TestCase
{
    public function test_identical_purchases_are_distinguished_by_occurrence_index(): void
    {
        $first = TransactionFingerprint::make('2026-10-12', 'Coffee Shop', -1250, 0);
        $second = TransactionFingerprint::make('2026-10-12', 'Coffee Shop', -1250, 1);

        $this->assertSame($first, TransactionFingerprint::make('2026-10-12', ' coffee  shop ', -1250, 0));
        $this->assertNotSame($first, $second);
    }
}
