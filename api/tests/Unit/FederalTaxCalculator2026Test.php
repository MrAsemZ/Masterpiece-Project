<?php

namespace Tests\Unit;

use App\Services\Tax\FederalTaxCalculator2026;
use App\Services\Tax\TaxArithmetic;
use App\Services\Tax\UnsupportedTaxScenario;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FederalTaxCalculator2026Test extends TestCase
{
    #[DataProvider('brackets')]
    public function test_irs_single_bracket_anchors(int $threshold, int $expected, int $below, int $above): void
    {
        $calculator = new FederalTaxCalculator2026;
        $this->assertSame($expected, $calculator->incomeTax($threshold - 1));
        $this->assertSame($expected, $calculator->incomeTax($threshold));
        $this->assertSame($expected, $calculator->incomeTax($threshold + 1));
        $this->assertSame($expected - $below, $calculator->incomeTax($threshold - 100));
        $this->assertSame($expected + $above, $calculator->incomeTax($threshold + 100));
    }

    public static function brackets(): array
    {
        return [
            [1_240_000, 124_000, 10, 12],
            [5_040_000, 580_000, 12, 22],
            [10_570_000, 1_796_600, 22, 24],
            [20_177_500, 4_102_400, 24, 32],
            [25_622_500, 5_844_800, 32, 35],
            [64_060_000, 19_297_925, 35, 37],
        ];
    }

    public function test_regular_se_threshold_and_social_security_cap(): void
    {
        $calculator = new FederalTaxCalculator2026;
        $this->assertSame(0, $calculator->selfEmploymentTax(39_999));
        $this->assertSame(6_120, $calculator->selfEmploymentTax(40_000));
        $this->assertSame(6_120, $calculator->selfEmploymentTax(40_001));
        $this->assertSame(2_822_835, $calculator->selfEmploymentTax(18_449_900));
        $this->assertSame(2_822_850, $calculator->selfEmploymentTax(18_450_000));
        $this->assertSame(2_822_853, $calculator->selfEmploymentTax(18_450_100));
        $this->assertSame(2_880_850, $calculator->selfEmploymentTax(20_450_000));
    }

    public function test_calculation_at_the_supported_earnings_boundary(): void
    {
        $calculator = new FederalTaxCalculator2026;
        $this->assertSame(2_867_800, $calculator->calculate(21_656_741, 0)['self_employment_tax_cents']);
        $this->expectException(UnsupportedTaxScenario::class);
        $calculator->calculate(21_656_742, 0);
    }

    public function test_zero_loss_standard_deduction_and_excess_payment(): void
    {
        $calculator = new FederalTaxCalculator2026;
        foreach ([0, -50_000] as $profit) {
            $result = $calculator->calculate($profit, 100);
            $this->assertSame($profit, $result['net_business_profit_cents']);
            $this->assertSame(1_610_000, $result['standard_deduction_cents']);
            $this->assertSame(0, $result['taxable_income_cents']);
            $this->assertSame(0, $result['total_tax_cents']);
            $this->assertSame(100, $result['recorded_payments_cents']);
            $this->assertSame(0, $result['remaining_tax_cents']);
        }
    }

    public function test_signed_rounding_and_overflow_limits(): void
    {
        $this->assertSame(1, TaxArithmetic::fraction(1, 1, 2));
        $this->assertSame(-1, TaxArithmetic::fraction(-1, 1, 2));
        $this->assertSame(0, TaxArithmetic::fraction(1, 49, 100));
        $this->assertSame(8_318_148_511_753_305, TaxArithmetic::fraction(9_007_199_254_740_991, 9_235, 10_000));
        $this->expectException(OverflowException::class);
        TaxArithmetic::add(9_007_199_254_740_991, 1);
    }
}
