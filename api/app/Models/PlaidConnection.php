<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlaidConnection extends Model
{
    protected $fillable = ['user_id', 'item_id', 'access_token', 'cursor', 'status', 'last_synced_at'];

    protected $hidden = ['item_id', 'access_token', 'cursor'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'last_synced_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }
}
