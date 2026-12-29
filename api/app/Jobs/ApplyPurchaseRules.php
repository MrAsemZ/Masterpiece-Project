<?php

namespace App\Jobs;

use App\Services\Review\PurchaseAutoApproval;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ApplyPurchaseRules implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $ownerId, public array $purchaseIds, public bool $afterAi = false) {}

    public function handle(PurchaseAutoApproval $automation): void
    {
        foreach ($this->purchaseIds as $id) {
            $automation->apply($this->ownerId, $id, $this->afterAi);
        }
    }
}
