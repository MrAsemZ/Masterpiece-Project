<?php

namespace Tests\Concerns;

use App\Services\Billing\PaidAccess;

trait WithPaidBookkeeping
{
    protected function setUpWithPaidBookkeeping(): void
    {
        $this->partialMock(PaidAccess::class)->shouldReceive('status')->andReturnUsing(fn () => [
            'state' => 'active', 'paid_until' => now()->addDay()->toISOString(),
        ]);
    }
}
