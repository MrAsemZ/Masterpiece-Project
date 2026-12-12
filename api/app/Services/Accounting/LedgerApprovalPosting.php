<?php

namespace App\Services\Accounting;

use App\Models\Transaction;
use App\Models\User;

class LedgerApprovalPosting implements ApprovalPosting
{
    public function __construct(
        private JournalPostingService $journal,
        private LedgerReportService $reports,
    ) {}

    public function post(Transaction $transaction): void
    {
        $this->journal->post($transaction);
    }

    public function dashboard(User $user, int $year): ?array
    {
        return $this->reports->dashboard($user, $year);
    }

    public function chartOfAccounts(User $user, int $year): array
    {
        return $this->reports->chartOfAccounts($user, $year);
    }
}
