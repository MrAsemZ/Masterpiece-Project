<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transaction extends Model
{
    protected $fillable = ['user_id', 'account_id', 'import_batch_id', 'category_id', 'transacted_at', 'description', 'amount_cents', 'fingerprint', 'occurrence_index', 'status'];

    protected function casts(): array
    {
        return ['transacted_at' => 'date', 'amount_cents' => 'integer', 'occurrence_index' => 'integer'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
    public function importBatch(): BelongsTo { return $this->belongsTo(ImportBatch::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function suggestions(): HasMany { return $this->hasMany(Suggestion::class); }
    public function journalEntries(): HasMany { return $this->hasMany(JournalEntry::class); }
}
