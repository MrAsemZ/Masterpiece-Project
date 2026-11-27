<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxPayment extends Model
{
    protected $fillable = ['user_id', 'tax_year', 'paid_on', 'amount_cents', 'note'];

    protected function casts(): array
    {
        return ['tax_year' => 'integer', 'paid_on' => 'date', 'amount_cents' => 'integer'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}
