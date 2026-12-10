<?php

namespace App\Services\Accounting;

use App\Models\Transaction;
use App\Models\User;

interface ApprovalPosting
{
    public function post(Transaction $transaction): void;

    /** @return array{totals: array|null, monthly_profit: array}|null */
    public function dashboard(User $user, int $year): ?array;

    /** @return array{balances: array<int, int>, group_totals: array<string, int>, revenue_cents: int, expenses_cents: int, deductible_expenses_cents: ?int}|null */
    public function chartOfAccounts(User $user, int $year): ?array;
}
