<?php

namespace App\Services\Tax;

use InvalidArgumentException;

final class FederalTaxCalculator2026
{
    public const YEAR = 2026;

    // IRS 2026 Form 1040-ES and Schedule SE. Amounts are expressed in cents.
    private const STANDARD_DEDUCTION = 1_610_000;
    private const SOCIAL_SECURITY_CAP = 18_450_000;
    private const ADDITIONAL_MEDICARE_THRESHOLD = 20_000_000;
    private const MINIMUM_SE_EARNINGS = 40_000;

    // IRS Rev. Proc. 2025-32, section 4.01, Table 3. Each pair is an upper bound and a percentage.
    private const SINGLE_BRACKETS = [
        [1_240_000, 10], [5_040_000, 12], [10_570_000, 22], [20_177_500, 24],
        [25_622_500, 32], [64_060_000, 35], [null, 37],
    ];

    public function calculate(int $profitCents, int $recordedPaymentCents): array
    {
        if ($recordedPaymentCents < 0) {
            throw new InvalidArgumentException('Recorded payment credit must be nonnegative.');
        }

        // Schedule SE line 4a uses 92.35% of positive business profit.
        // A business loss remains visible but starts with zero self-employment earnings.
        $earnings = TaxArithmetic::fraction(max(0, TaxArithmetic::checked($profitCents)), 9_235, 10_000);
        if ($earnings > self::ADDITIONAL_MEDICARE_THRESHOLD) {
            throw new UnsupportedTaxScenario('Net self-employment earnings exceed the supported Medicare threshold.');
        }
        $selfEmployment = $this->selfEmploymentTax($earnings);

        // Schedule SE line 13 adjusts income by half of regular self-employment tax.
        // The adjustment reduces taxable income while the full regular SE charge stays in the total.
        $adjustment = TaxArithmetic::fraction($selfEmployment, 1, 2);
        $taxableIncome = $profitCents > 0 ? max(0, $profitCents - $adjustment - self::STANDARD_DEDUCTION) : 0;
        $incomeTax = $this->incomeTax($taxableIncome);
        $total = TaxArithmetic::add($selfEmployment, $incomeTax);
        $appliedPayments = TaxArithmetic::checked($recordedPaymentCents);

        return [
            'net_business_profit_cents' => $profitCents,
            'self_employment_tax_cents' => $selfEmployment,
            'self_employment_tax_deduction_cents' => $adjustment,
            'standard_deduction_cents' => self::STANDARD_DEDUCTION,
            'taxable_income_cents' => $taxableIncome,
            'federal_income_tax_cents' => $incomeTax,
            'total_tax_cents' => $total,
            'recorded_payments_cents' => $appliedPayments,
            'remaining_tax_cents' => max(0, TaxArithmetic::add($total, -$appliedPayments)),
            'next_payment' => null,
        ];
    }

    // Schedule SE lines 4c and 10–12 apply the minimum and the Social Security cap.
    // At $400 the full earnings base enters the calculation. Regular Medicare keeps accruing above the cap.
    public function selfEmploymentTax(int $earningsCents): int
    {
        if ($earningsCents < self::MINIMUM_SE_EARNINGS) {
            return 0;
        }

        $socialSecurity = TaxArithmetic::fraction(min($earningsCents, self::SOCIAL_SECURITY_CAP), 124, 1_000);
        $medicare = TaxArithmetic::fraction($earningsCents, 29, 1_000);

        return TaxArithmetic::add($socialSecurity, $medicare);
    }

    // Accumulate hundredths of a cent. The checked cents range times 37 fits in a PHP integer.
    // Moving into a higher bracket changes the rate only on the dollars above its lower bound.
    public function incomeTax(int $taxableIncomeCents): int
    {
        $remaining = max(0, TaxArithmetic::checked($taxableIncomeCents));
        $hundredthsOfCent = 0;
        $lower = 0;

        foreach (self::SINGLE_BRACKETS as [$upper, $percent]) {
            $slice = $upper === null ? $remaining : min($remaining, $upper - $lower);
            $hundredthsOfCent += $slice * $percent;
            $remaining -= $slice;
            if ($remaining === 0) {
                break;
            }

            $lower = $upper;
        }

        return intdiv($hundredthsOfCent + 50, 100);
    }
}
