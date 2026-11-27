<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    protected $fillable = ['journal_entry_id', 'account_id', 'debit_cents', 'credit_cents', 'memo'];

    protected function casts(): array
    {
        return ['debit_cents' => 'integer', 'credit_cents' => 'integer'];
    }

    public function journalEntry(): BelongsTo { return $this->belongsTo(JournalEntry::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
}
