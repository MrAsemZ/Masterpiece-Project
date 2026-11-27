<?php

namespace App\Services;

use DateTimeInterface;

class TransactionFingerprint
{
    public static function make(
        DateTimeInterface|string $date,
        string $description,
        int $amountCents,
        int $occurrenceIndex,
    ): string {
        $normalizedDate = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : substr($date, 0, 10);
        $normalizedDescription = mb_strtolower(trim(preg_replace('/\s+/', ' ', $description) ?? ''));

        return hash('sha256', implode('|', [
            $normalizedDate,
            $normalizedDescription,
            (string) $amountCents,
            (string) max(0, $occurrenceIndex),
        ]));
    }
}
