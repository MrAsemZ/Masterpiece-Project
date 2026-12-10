<?php

namespace App\Jobs;

use App\Services\Banking\PlaidSync;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncPlaidConnection implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $connectionId) {}

    public function backoff(): array
    {
        return [15, 60];
    }

    public function handle(PlaidSync $sync): void
    {
        $sync->run($this->connectionId);
    }
}
