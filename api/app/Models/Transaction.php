<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    public ?string $suggestionProgress = null;
    public ?string $approvalBlocker = null;
    public ?array $refundReview = null;

    protected $fillable = ['user_id', 'account_id', 'import_batch_id', 'category_id', 'transacted_at', 'description', 'merchant', 'amount_cents', 'fingerprint', 'occurrence_index', 'status', 'plaid_connection_id', 'plaid_transaction_id', 'bank_feed_state', 'review_resolution', 'duplicate_of_transaction_id'];

    public function scopePendingFeed(Builder $query): Builder
    {
        return $query->where('status', 'pending')
            ->where(fn ($rows) => $rows->whereNull('bank_feed_state')->orWhere('bank_feed_state', '!=', 'removed'));
    }

    public function scopeAvailableForReview(Builder $query): Builder
    {
        return $query->pendingFeed()->where(fn ($rows) =>
            $rows->whereNull('review_resolution')->orWhere('review_resolution', 'reconciliation'));
    }

    public function scopeInReviewQueue(Builder $query): Builder
    {
        return $query->pendingFeed()->whereNull('review_resolution');
    }

    public function scopeMissingPosting(Builder $query): Builder
    {
        return $query->where('status', 'approved')->whereDoesntHave('journalEntries',
            fn ($entries) => $entries->whereColumn('journal_entries.user_id', 'transactions.user_id'));
    }

    // Compare separate sources within this customer and keep repeated purchases on the same source.
    // A possible overlap requires an individual decision, never an automatic merge.
    public function scopeWithOverlap(Builder $query): Builder
    {
        return $query->addSelect(['possible_overlap' => $this->overlappingTransactions()]);
    }

    public function scopeWithoutOverlap(Builder $query): Builder
    {
        return $query->whereNotExists($this->overlappingTransactions()->toBase());
    }

    private function overlappingTransactions(): Builder
    {
        $sandboxReview = app()->environment('local', 'testing')
            && config('rasin.plaid.base_url', 'https://sandbox.plaid.com') === 'https://sandbox.plaid.com';

        return self::query()->from('transactions as other')
            ->select('other.id')->whereColumn('other.user_id', 'transactions.user_id')
            ->whereColumn('other.transacted_at', 'transactions.transacted_at')
            ->whereColumn('other.amount_cents', 'transactions.amount_cents')
            ->whereColumn('other.account_id', '!=', 'transactions.account_id')
            ->when($sandboxReview, fn (Builder $matches) => $matches->where(fn (Builder $rows) =>
                $rows->whereNull('transactions.plaid_connection_id')->orWhereNull('transactions.plaid_transaction_id')
                    ->orWhereNull('other.plaid_connection_id')->orWhereNull('other.plaid_transaction_id')))
            ->where(fn ($rows) => $rows->whereNull('other.bank_feed_state')->orWhere('other.bank_feed_state', '!=', 'removed'))
            ->where(fn ($rows) => $rows->whereNull('other.review_resolution')->orWhereNotIn('other.review_resolution', ['duplicate', 'matched']))
            ->where(fn ($rows) => $rows->whereColumn('other.description', 'transactions.description')
                ->orWhere(fn ($merchants) => $merchants->where('other.merchant', '!=', '')
                    ->whereColumn('other.merchant', 'transactions.merchant')))
            ->orderByRaw('CASE WHEN other.review_resolution IS NULL AND other.bank_feed_state IS NULL THEN 0 ELSE 1 END')
            ->orderByRaw("CASE WHEN other.status = 'approved' THEN 0 ELSE 1 END")
            ->orderBy('other.id')->limit(1);
    }

    protected function casts(): array
    {
        return ['transacted_at' => 'date', 'amount_cents' => 'integer', 'occurrence_index' => 'integer'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
    public function importBatch(): BelongsTo { return $this->belongsTo(ImportBatch::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function refundedPurchase(): BelongsTo { return $this->belongsTo(self::class, 'refund_of_transaction_id'); }
    public function suggestions(): HasMany { return $this->hasMany(Suggestion::class); }
    public function pendingSuggestion(): HasOne
    {
        return $this->hasOne(Suggestion::class)->ofMany(['id' => 'max'], fn ($query) => $query->where('status', 'pending'));
    }
    public function journalEntries(): HasMany { return $this->hasMany(JournalEntry::class); }

    public function automaticApproval(): HasOne
    {
        return $this->hasOne(AuditLog::class, 'subject_id')
            ->where('subject_type', $this->getMorphClass())->where('action', 'transaction.auto_approved');
    }
}
