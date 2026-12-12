<?php

namespace App\Services\Accounting;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class LedgerReportService
{
    public function __construct(
        private LedgerIntegrityService $integrity,
        private VerifiedLedgerReader $ledger,
    ) {}

    // Read the journal from one consistent snapshot using the bank's transaction date.
    // Approving a December purchase in January keeps it in December's profit.
    public function dashboard(User $user, int $year): ?array
    {
        $book = DB::transaction(fn () => $this->read($user, $year, false));
        if ($book['months'] === []) {
            return null;
        }

        $series = [];
        $lastMonth = (int) substr($book['through'], 5, 2);
        for ($month = 1; $month <= $lastMonth; $month++) {
            $label = sprintf('%04d-%02d', $year, $month);
            $series[] = ['month' => $label, 'net_profit_cents' => $book['months'][$label] ?? 0];
        }

        return [
            'totals' => [
                'revenue_cents' => $book['revenue_cents'],
                'expenses_cents' => $book['expenses_cents'],
                'net_profit_cents' => $this->integrity->add($book['revenue_cents'], -$book['expenses_cents']),
                'tax_set_aside_cents' => null,
            ],
            'monthly_profit' => $series,
        ];
    }

    // Carry assets, liabilities and equity through the cut-off, with annual operating flows.
    // The new year starts a new profit calculation while bank and card movements carry forward.
    public function chartOfAccounts(User $user, int $year): array
    {
        $book = DB::transaction(fn () => $this->read($user, $year, true));
        unset($book['months'], $book['through']);

        return $book + ['deductible_expenses_cents' => null];
    }

    // Validate coverage in both directions, then use only journal lines for money.
    // An approval from before posting was enabled cannot silently disappear from reports.
    private function read(User $user, int $year, bool $cumulative): array
    {
        $first = "{$year}-01-01";
        $through = min("{$year}-12-31", today()->toDateString());
        $from = $cumulative ? '1000-01-01' : $first;
        $accounts = $user->accounts()->get()->keyBy('id');
        $balances = $accounts->map(fn () => 0)->all();
        $months = [];

        foreach ($this->ledger->entries($user, $from, $through, $accounts) as [$entry]) {
            $date = $entry->posted_at->toDateString();
            $month = substr($date, 0, 7);
            if ($date >= $first) {
                $months[$month] ??= 0;
            }

            foreach ($entry->lines as $line) {
                $type = $accounts[$line->account_id]->type;
                $operating = $type === 'income' || $type === 'expense';
                if ($operating && $date < $first) {
                    continue;
                }

                // Assets and expenses normally increase on the debit side, all other types on credit.
                // Cash received increases assets, while card purchases increase the amount owed.
                $netDebit = $line->debit_cents - $line->credit_cents;
                $movement = in_array($type, ['asset', 'expense'], true) ? $netDebit : -$netDebit;
                $balances[$line->account_id] = $this->integrity->add($balances[$line->account_id], $movement);

                // Only income and expense lines enter profit, using full booked cents.
                // Withdrawals change equity, and tax percentages never change what was spent.
                if ($operating) {
                    $months[$month] = $this->integrity->add($months[$month], -$netDebit);
                }
            }
        }

        $groups = [];
        foreach ($accounts as $account) {
            $type = $account->type;
            $groups[$type] = $this->integrity->add($groups[$type] ?? 0, $balances[$account->id]);
        }

        return [
            'balances' => $balances,
            'group_totals' => $groups,
            'revenue_cents' => $groups['income'] ?? 0,
            'expenses_cents' => $groups['expense'] ?? 0,
            'months' => $months,
            'through' => $through,
        ];
    }
}
