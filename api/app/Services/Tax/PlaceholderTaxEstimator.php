<?php

namespace App\Services\Tax;

use App\Models\User;

class PlaceholderTaxEstimator implements TaxEstimator
{
    public function estimate(User $user, int $taxYear): array
    {
        // TODO(user): Calculate the federal estimate from the approved books.
        // These zero values are a placeholder for the demo.
        return [
            'profile' => ['tax_year' => $taxYear, 'filing_status' => 'single', 'jurisdiction' => 'US federal'],
            'payments' => [],
            'estimate' => [
                'approved_transaction_count' => 0,
                'net_business_profit_cents' => 0,
                'deductible_expenses_cents' => 0,
                'self_employment_tax_cents' => 0,
                'self_employment_tax_deduction_cents' => 0,
                'standard_deduction_cents' => 0,
                'taxable_income_cents' => 0,
                'federal_income_tax_cents' => 0,
                'total_tax_cents' => 0,
                'recorded_payments_cents' => 0,
                'remaining_tax_cents' => 0,
                'next_payment' => null,
            ],
            'is_placeholder' => true,
        ];
    }
}
