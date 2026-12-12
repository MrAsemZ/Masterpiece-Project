<?php

namespace App\Services\Tax;

use InvalidArgumentException;
use OverflowException;

final class TaxArithmetic
{
    private const MAX_CENTS = 9_007_199_254_740_991;

    public static function checked(int $cents): int
    {
        if ($cents > self::MAX_CENTS || $cents < -self::MAX_CENTS) {
            throw new OverflowException('A tax amount exceeds the exact cents range.');
        }

        return $cents;
    }

    public static function add(int $left, int $right): int
    {
        return self::checked(self::checked($left) + self::checked($right));
    }

    // Split the integer quotient and remainder before multiplying a rate of at most one.
    // This keeps large amounts exact and rounds a half cent away from zero.
    public static function fraction(int $cents, int $numerator, int $denominator): int
    {
        if ($denominator < 1 || $numerator < 0 || $numerator > $denominator) {
            throw new InvalidArgumentException('Invalid tax ratio.');
        }

        $magnitude = abs(self::checked($cents));
        $remainder = $magnitude % $denominator;
        if ($numerator !== 0 && $remainder > intdiv(PHP_INT_MAX, $numerator)) {
            throw new OverflowException('A tax ratio exceeds the exact arithmetic range.');
        }

        $product = $remainder * $numerator;
        $roundedCents = intdiv($magnitude, $denominator) * $numerator + intdiv($product, $denominator);
        if ($product % $denominator >= $denominator - $product % $denominator) {
            $roundedCents++;
        }

        return $cents < 0 ? -$roundedCents : $roundedCents;
    }
}
