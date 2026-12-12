<?php

namespace App\Services\Tax;

use App\Models\Category;

final class DeductibleExpensePolicy
{
    // Apply the confirmed rate once to the entire category's net expense for the year.
    // Two small purchases in the same category should be rounded together.
    public function deductibleCents(Category $category, int $netExpenseCents): int
    {
        if ($category->kind !== 'expense') {
            return 0;
        }

        $systemCode = $category->user_id === null ? $category->account_code : null;
        if ($systemCode === '6300') {
            throw new UnsupportedTaxScenario('Vehicle expenses require separate tax review.');
        }
        if (! $category->is_reviewed) {
            return 0;
        }

        $percent = $category->deductible_percentage;
        if ($percent < 0 || $percent > 100) {
            throw new UnsupportedTaxScenario('A category has an invalid deduction percentage.');
        }

        // Schedule C line 24b caps ordinary qualifying meals in this scenario.
        // A Meals category already set to 50% keeps that rate.
        $percent = $systemCode === '5600' ? min($percent, 50) : $percent;

        return TaxArithmetic::fraction($netExpenseCents, $percent, 100);
    }
}
