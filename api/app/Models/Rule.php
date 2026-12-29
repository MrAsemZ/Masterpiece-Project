<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Rule extends Model
{
    protected $fillable = ['user_id', 'category_id', 'name', 'conditions', 'is_active'];

    protected function casts(): array
    {
        return ['conditions' => 'array', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function category(): BelongsTo { return $this->belongsTo(Category::class); }

    public function scopeMerchantSuggestions(Builder $query): Builder
    {
        return $query->whereNotNull('conditions->match');
    }

    public function scopePurchaseAutomation(Builder $query): Builder
    {
        return $query->whereIn('conditions->auto_approval', ['ai_category', 'exact', 'meals', 'recurring']);
    }
}
