<?php

namespace App\Services\Notifications;

use App\Mail\DailyDigestMail;
use App\Models\DailyDigestDelivery;
use App\Models\DailyDigestPreference;
use App\Models\Suggestion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DailyDigestSender
{
    public static function available(): bool
    {
        return (bool) config('rasin.daily_digest.enabled', false)
            && config('mail.mailers.'.config('mail.default').'.transport') === 'smtp';
    }

    /** @return array{sent: int, failed: int} */
    public function sendDue(CarbonImmutable $now): array
    {
        $result = ['sent' => 0, 'failed' => 0];
        if (! self::available()) {
            return $result;
        }

        $zones = DailyDigestPreference::query()->where('enabled', true)->distinct()->pluck('timezone');
        foreach ($zones as $timezone) {
            $localNow = $now->setTimezone($timezone);
            $minutesSinceMidnight = ($localNow->hour * 60) + $localNow->minute;
            if ($minutesSinceMidnight < 5 || $minutesSinceMidnight >= 65) {
                continue;
            }

            $midnight = $localNow->startOfDay();
            $previous = $midnight->subDay()->startOfDay();
            $day = $previous->toDateString();
            DailyDigestPreference::query()->where('enabled', true)
                ->where('timezone', $timezone)
                ->where('enabled_since', '<', $midnight->utc())
                ->whereHas('user', fn (Builder $user) => $this->activeCustomers($user))
                ->whereNotExists(function ($query) use ($day) {
                    $query->from('daily_digest_deliveries')
                        ->whereColumn('daily_digest_deliveries.user_id', 'daily_digest_preferences.user_id')
                        ->where('digest_on', $day);
                })
                ->with('user')
                ->chunkById(100, function ($preferences) use ($timezone, $day, $previous, $midnight, &$result): void {
                    foreach ($preferences as $preference) {
                        $status = $this->deliver($preference, $timezone, $day, $previous->utc(), $midnight->utc());
                        if (isset($result[$status])) {
                            $result[$status]++;
                        }
                    }
                });
        }

        return $result;
    }

    private function activeCustomers(Builder $query): Builder
    {
        return $query->where('is_admin', false)->whereNull('suspended_at')->whereNull('anonymized_at');
    }

    private function deliver(DailyDigestPreference $preference, string $zone, string $day, CarbonImmutable $start, CarbonImmutable $end): string
    {
        $counts = $this->counts($preference->user, $start, $end);
        $hasActivity = $counts['transactions'] + $counts['suggestions'] + $counts['accepted'] + $counts['corrected'] > 0;

        $claimed = DB::transaction(function () use ($preference, $zone, $day, $end, $hasActivity) {
            $customer = $this->activeCustomers(User::query())->lockForUpdate()->find($preference->user_id);
            $current = DailyDigestPreference::query()->lockForUpdate()->find($preference->id);
            if (! $customer || ! $current?->enabled || $current->timezone !== $zone || $current->enabled_since >= $end) {
                return null;
            }

            $delivery = DailyDigestDelivery::query()->firstOrCreate(
                ['user_id' => $customer->id, 'digest_on' => $day],
                ['status' => $hasActivity ? 'claimed' : 'skipped'],
            );

            return $hasActivity && $delivery->wasRecentlyCreated ? [$delivery, $customer->email] : null;
        });

        if ($claimed === null) {
            return 'skipped';
        }

        [$delivery, $email] = $claimed;
        try {
            Mail::to($email)->send(new DailyDigestMail($day, $zone, $counts));
        } catch (Throwable) {
            $delivery->update(['status' => 'failed']);

            return 'failed';
        }

        $delivery->update(['status' => 'sent']);

        return 'sent';
    }

    /** @return array<string, int> */
    private function counts(User $user, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $transactions = $user->transactions()
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->where(fn ($query) => $query->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed'))
            ->count();
        $suggestions = Suggestion::query()->where('user_id', $user->id)->whereNotNull('suggested_category_id')
            ->where('created_at', '>=', $start)->where('created_at', '<', $end);
        $approved = Suggestion::query()->where('user_id', $user->id)->where('status', 'approved')
            ->whereNotNull('suggested_category_id')->whereNotNull('approved_category_id')
            ->where('approved_at', '>=', $start)->where('approved_at', '<', $end);

        return [
            'transactions' => $transactions,
            'suggestions' => (clone $suggestions)->count(),
            'ai_suggestions' => (clone $suggestions)->where('source', 'ai')->count(),
            'rule_suggestions' => $suggestions->where('source', 'rule')->count(),
            'accepted' => (clone $approved)->whereColumn('approved_category_id', 'suggested_category_id')->count(),
            'corrected' => $approved->whereColumn('approved_category_id', '!=', 'suggested_category_id')->count(),
        ];
    }
}
