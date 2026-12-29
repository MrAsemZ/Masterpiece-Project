<?php

use App\Jobs\SyncPlaidConnection;
use App\Models\PlaidConnection;
use App\Services\Notifications\DailyDigestSender;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('rasin:digest', function (DailyDigestSender $digests): int {
    $result = $digests->sendDue(CarbonImmutable::now());
    $this->line("Daily summaries: {$result['sent']} sent, {$result['failed']} failed.");

    return $result['failed'] > 0 ? 1 : 0;
})->purpose('Send opted-in customers a summary for their previous local day');

Schedule::command('rasin:digest')->everyFiveMinutes()->withoutOverlapping()
    ->when(fn () => DailyDigestSender::available());

Schedule::call(function () {
    PlaidConnection::query()->whereIn('status', ['connected', 'pending'])
        ->whereHas('user', fn ($users) => $users->customers()->whereNull('suspended_at')->whereNull('anonymized_at'))
        ->where(fn ($query) => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<=', now()->subHours(6)))
        ->eachById(fn ($item) => SyncPlaidConnection::dispatch($item->id));
})->name('rasin:bank-catch-up')->hourly()->withoutOverlapping()
    ->when(fn () => config('rasin.plaid.catch_up') && config('queue.default') !== 'sync');
