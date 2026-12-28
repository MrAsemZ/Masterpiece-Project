<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Account extends Model
{
    protected $fillable = ['user_id', 'category_id', 'parent_account_id', 'code', 'name', 'type', 'is_system', 'is_active'];

    protected function casts(): array
    {
        return ['parent_account_id' => 'integer', 'is_system' => 'boolean', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }
    public function journalLines(): HasMany { return $this->hasMany(JournalLine::class); }

    public function isManual(): bool
    {
        return ! $this->is_system && $this->category_id === null && $this->plaid_connection_id === null
            && in_array($this->type, ['asset', 'liability', 'equity'], true);
    }

    public function scopeImportable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereNull('plaid_connection_id')->whereIn('type', ['asset', 'liability']);
    }

    public function canImport(): bool
    {
        return $this->is_active && $this->plaid_connection_id === null && in_array($this->type, ['asset', 'liability'], true);
    }
}
