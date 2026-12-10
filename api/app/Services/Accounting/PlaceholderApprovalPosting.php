<?php

namespace App\Services\Accounting;

use App\Models\Transaction;
use App\Models\User;

class PlaceholderApprovalPosting implements ApprovalPosting
{
    public function post(Transaction $transaction): void
    {
        // TODO(user): Append the balanced journal entry and its lines here.
        // Approval currently changes the transaction status only.
    }

    public function dashboard(User $user, int $year): ?array
    {
        // TODO(user): Read approved ledger totals for the selected year.
        // Empty totals keep the customer dashboard from showing invented amounts.
        return null;
    }

    public function chartOfAccounts(User $user, int $year): ?array
    {
        // TODO(user): Supply per-account balances and group totals for the period.
        // The chart currently lists real accounts with placeholder balances.
        return null;
    }
}
