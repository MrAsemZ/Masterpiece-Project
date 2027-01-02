<?php

namespace App\Services\Categorization;

use App\Models\Transaction;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

final class SuggestionProgress
{
    public static function key(int $userId, int $id): string
    {
        return "suggestion:$userId:$id";
    }

    // Keep expiring status separate from durable suggestions and the accounting record.
    // Losing cache must never prevent review or be treated as a successful model call.
    public static function record(int $userId, array $ids, string $state): void
    {
        try {
            $keys = array_map(fn ($id) => self::key($userId, $id), $ids);
            $active = in_array($state, ['queued', 'running', 'retrying'], true);
            $value = $active ? ['state' => $state, 'since' => now()->timestamp] : $state;
            Cache::putMany(array_fill_keys($keys, $value), $active ? 600 : 3600);
        } catch (Throwable) {
            // Progress is optional. Review uses the persisted suggestion first.
        }
    }

    // Existing workers can still write plain strings until their next restart.
    // Flag long waits without assuming a request failed or starting a duplicate.
    public static function cachedState(mixed $value): ?string
    {
        if (! is_array($value)) {
            return is_string($value) ? $value : null;
        }

        return now()->timestamp - $value['since'] >= 90 ? 'delayed' : $value['state'];
    }

    public static function busy(?string $state): bool
    {
        return in_array($state, ['queued', 'running', 'retrying', 'delayed'], true);
    }

    public static function attach(Collection $rows): void
    {
        $keys = $rows->filter(fn ($row) => self::ruleSuggestionPending($row))
            ->map(fn ($row) => self::key($row->user_id, $row->id))->values()->all();
        try {
            $states = $keys ? Cache::many($keys) : [];
        } catch (Throwable) {
            $states = [];
        }

        foreach ($rows as $row) {
            $row->suggestionProgress = self::cachedState($states[self::key($row->user_id, $row->id)] ?? null);
        }
    }

    public static function eligible(Transaction $row): bool
    {
        return self::ruleSuggestionPending($row) && $row->pendingSuggestion->suggested_category_id === null;
    }

    private static function ruleSuggestionPending(Transaction $row): bool
    {
        $suggestion = $row->pendingSuggestion;

        return $row->status === 'pending' && $row->category_id === null && $row->review_resolution === null
            && $row->bank_feed_state !== 'removed' && $suggestion !== null
            && (int) $suggestion->user_id === (int) $row->user_id
            && $suggestion->source === 'rule' && in_array($suggestion->ai_model, ['keyword-rules', 'merchant-rules'], true);
    }

    public static function state(Transaction $row): string
    {
        return match (true) {
            $row->category_id !== null => 'assigned',
            self::busy($row->suggestionProgress) => $row->suggestionProgress,
            $row->pendingSuggestion?->suggested_category_id !== null => 'suggested',
            ! self::eligible($row) => 'manual',
            default => $row->suggestionProgress ?? 'unknown',
        };
    }
}
