<?php

namespace App\Services\Review;

class ConfidenceBand
{
    public const HIGH = 80;

    public const MEDIUM = 50;

    public static function for(int $confidence): string
    {
        return match (true) {
            $confidence >= self::HIGH => 'high',
            $confidence >= self::MEDIUM => 'medium',
            default => 'low',
        };
    }
}
