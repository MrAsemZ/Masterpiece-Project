<?php

namespace App\Models;

use App\Services\Auth\AccountEmailDelivery;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'sms_phone', 'sms_phone_verified_at'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasApiTokens;

    protected $fillable = ['name', 'business_name', 'email', 'password'];

    protected $appends = ['status'];

    public function getStatusAttribute(): string
    {
        if ($this->anonymized_at !== null) {
            return 'closed';
        }

        return $this->suspended_at !== null ? 'suspended' : 'active';
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
            'suspended_at' => 'datetime',
            'anonymized_at' => 'datetime',
            'last_active_at' => 'datetime',
            'sms_phone' => 'encrypted',
            'sms_phone_verified_at' => 'datetime',
        ];
    }

    public function hasSmsOtp(): bool
    {
        return ! $this->is_admin && $this->sms_phone_verified_at !== null && $this->sms_phone !== null;
    }

    public function sendEmailVerificationNotification(): void
    {
        app(AccountEmailDelivery::class)->send($this);
    }

    public function scopeCustomers(Builder $query): Builder
    {
        return $query->where('is_admin', false);
    }

    public function scopePaying(Builder $query): Builder
    {
        return $query->whereNotNull('stripe_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function suggestions(): HasMany
    {
        return $this->hasMany(Suggestion::class);
    }

    public function importBatches(): HasMany
    {
        return $this->hasMany(ImportBatch::class);
    }

    public function rules(): HasMany
    {
        return $this->hasMany(Rule::class);
    }

    public function journalEntries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    public function taxPayments(): HasMany
    {
        return $this->hasMany(TaxPayment::class);
    }

    public function chatMessages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function stripeCustomer(): HasOne
    {
        return $this->hasOne(StripeCustomer::class);
    }

    public function stripeSubscriptions(): HasMany
    {
        return $this->hasMany(StripeSubscription::class);
    }

    public function stripeInvoices(): HasMany
    {
        return $this->hasMany(StripeInvoice::class);
    }

    public function activeStripeSubscription(): HasOne
    {
        return $this->hasOne(StripeSubscription::class)
            ->whereNotIn('status', StripeSubscription::TERMINAL_STATUSES)
            ->latest('current_period_end');
    }
}
