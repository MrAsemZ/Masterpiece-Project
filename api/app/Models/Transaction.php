<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    protected $fillable = ['user_id', 'account_id', 'import_batch_id', 'category_id', 'transacted_at', 'description', 'merchant', 'amount_cents', 'fingerprint', 'occurrence_index', 'status', 'plaid_connection_id', 'plaid_transaction_id', 'bank_feed_state'];

    public function scopeAvailableForReview(Builder $query): Builder
    {
        return $query->where('status', 'pending')
            ->where(fn ($rows) => $rows->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed'));
    }

    protected function casts(): array
    {
        return ['transacted_at' => 'date', 'amount_cents' => 'integer', 'occurrence_index' => 'integer'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
    public function importBatch(): BelongsTo { return $this->belongsTo(ImportBatch::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function suggestions(): HasMany { return $this->hasMany(Suggestion::class); }
    public function pendingSuggestion(): HasOne
    {
        return $this->hasOne(Suggestion::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', 'pending'));
    }
    public function journalEntries(): HasMany { return $this->hasMany(JournalEntry::class); }
}
