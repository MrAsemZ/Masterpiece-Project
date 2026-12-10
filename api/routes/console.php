<?php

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
