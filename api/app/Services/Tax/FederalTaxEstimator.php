<?php

namespace App\Services\Tax;

use App\Http\Resources\Api\TaxPaymentResource;
use App\Models\User;
use App\Services\Accounting\VerifiedLedgerReader;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use OverflowException;

final class FederalTaxEstimator implements TaxEstimator
{
    public function __construct(
        private VerifiedLedgerReader $ledger,
        private DeductibleExpensePolicy $expenses,
        private FederalTaxCalculator2026 $calculator,
    ) {}

    // Read the ledger, category settings and payments in one transaction snapshot.
    // The estimate should reflect the same records as its displayed payment history.
    public function estimate(User $user, int $taxYear): array
    {
        if ($taxYear !== FederalTaxCalculator2026::YEAR) {
            throw ValidationException::withMessages(['year' => 'The federal preview supports 2026 only.']);
        }

        $asOf = today('UTC')->toDateString();
        try {
            return DB::transaction(fn () => $this->read($user, $taxYear, $asOf));
        } catch (UnsupportedTaxScenario|OverflowException $error) {
            abort(409, $error->getMessage());
        }
    }

    private function read(User $user, int $year, string $asOf): array
    {
        $from = "{$year}-01-01";
        $through = min("{$year}-12-31", $asOf);
        abort_if($user->transactions()->availableForReview()->whereBetween('transacted_at', [$from, $through])->exists(),
            409, 'Resolve pending transactions in this tax period before estimating.');

        $accounts = $user->accounts()->get()->keyBy('id');
        $income = 0;
        $expenses = [];
        $categories = [];
        $hasIncome = false;
        $approved = 0;

        // Aggregate only the operating side of each verified journal posting.
        // The bank or card line describes the same movement and must never count twice.
        foreach ($this->ledger->entries($user, $from, $through, $accounts) as [$entry, $category]) {
            $approved++;
            foreach ($entry->lines as $line) {
                $type = $accounts[$line->account_id]->type;
                if ($type === 'income') {
                    $hasIncome = true;
                    $income = TaxArithmetic::add($income, $line->credit_cents - $line->debit_cents);
                } elseif ($type === 'expense') {
                    $categories[$category->id] = $category;
                    $expenses[$category->id] = TaxArithmetic::add(
                        $expenses[$category->id] ?? 0, $line->debit_cents - $line->credit_cents,
                    );
                }
            }
        }

        $payments = $user->taxPayments()->where('tax_year', $year)->orderByDesc('paid_on')->orderByDesc('id')->get();
        $result = [
            'profile' => ['tax_year' => $year, 'filing_status' => 'single', 'jurisdiction' => 'US federal'],
            'payments' => $payments->map(TaxPaymentResource::paymentData(...))->all(),
            'estimate' => null,
            'is_placeholder' => false,
        ];
        if (! $hasIncome && $expenses === []) {
            return $result;
        }

        $deductible = 0;
        foreach ($expenses as $id => $cents) {
            $deductible = TaxArithmetic::add($deductible, $this->expenses->deductibleCents($categories[$id], $cents));
        }

        // Credit each recorded payment by its assigned tax year and actual payment date.
        // A January payment can cover last year's tax, while a future-dated record has no credit yet.
        $credit = 0;
        foreach ($payments as $payment) {
            if ($payment->paid_on->toDateString() <= $asOf && $payment->amount_cents > 0) {
                $credit = TaxArithmetic::add($credit, $payment->amount_cents);
            }
        }

        $result['estimate'] = $this->calculator->calculate(TaxArithmetic::add($income, -$deductible), $credit) + [
            'approved_transaction_count' => $approved,
            'deductible_expenses_cents' => $deductible,
        ];

        return $result;
    }
}
