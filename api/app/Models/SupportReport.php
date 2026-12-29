<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupportReport extends Model
{
    public const PAGES = [
        '/app' => 'Dashboard',
        '/app/bank-connections' => 'Bank connections',
        '/app/import' => 'Import',
        '/app/review' => 'Review Queue',
        '/app/transactions' => 'Transactions',
        '/app/rules' => 'Rules',
        '/app/accounts' => 'Chart of Accounts',
        '/app/tax' => 'Tax Estimate',
        '/app/assistant' => 'AI Assistant',
        '/app/profile' => 'Profile',
        '/app/help' => 'Help',
    ];

    public const ERROR_ACTIONS = [
        'dashboard', 'accounts', 'chart', 'bankConnections', 'plaidLinkToken', 'bankSync', 'importCreate', 'importStatus',
        'review', 'reviewCategory', 'approve', 'bulkApprove', 'suggest', 'transactions', 'categoryCreate',
        'merchantRules', 'purchaseRules', 'tax', 'assistantHistory', 'assistantSend', 'profileUpdate', 'billing', 'billingCheckout',
    ];

    public const STATUSES = ['new', 'resolved'];

    protected $fillable = ['user_id', 'request_key', 'reply_email', 'page', 'attempted_action', 'description', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
