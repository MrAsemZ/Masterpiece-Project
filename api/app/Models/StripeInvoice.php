<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StripeInvoice extends Model
{
    protected $fillable = [
        'user_id',
        'stripe_invoice_id',
        'stripe_customer_id',
        'stripe_subscription_id',
        'amount_cents',
        'currency',
        'status',
        'hosted_invoice_url',
        'invoice_pdf',
        'issued_at',
        'paid_at',
        'coverage_start',
        'coverage_end',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'amount_cents' => 'integer',
            'issued_at' => 'datetime',
            'paid_at' => 'datetime',
            'coverage_start' => 'datetime',
            'coverage_end' => 'datetime',
        ];
    }

    public function scopePaidUsd(Builder $query): Builder
    {
        return $query->where('stripe_invoices.status', 'paid')
            ->where('stripe_invoices.currency', 'usd')
            ->where('stripe_invoices.amount_cents', '>', 0);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
