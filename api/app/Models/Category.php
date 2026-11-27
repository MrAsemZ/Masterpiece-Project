<?php

namespace App\Models;

use App\Services\CategoryNameUniqueness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class Category extends Model
{
    protected $fillable = ['user_id', 'name', 'kind', 'deductible_percentage', 'account_code', 'created_by', 'is_reviewed', 'is_active'];

    protected static function booted(): void
    {
        static::creating(function (Category $category): void {
            $category->created_by ??= $category->user_id === null ? 'system' : 'user';

            if (($category->created_by === 'system') !== ($category->user_id === null)) {
                throw ValidationException::withMessages(['created_by' => 'System categories are global; user and AI categories require an owner.']);
            }

            if ($category->created_by === 'ai') {
                $category->deductible_percentage = match ($category->kind) {
                    'expense' => 100,
                    default => 0,
                };
                $category->is_reviewed = false;
            } else {
                $category->is_reviewed ??= true;
            }

            if ($category->user_id !== null) {
                $category->account_code = app(\App\Services\CategoryAccountCodeAllocator::class)
                    ->next((int) $category->user_id, (string) $category->kind);
            }
        });

        static::saving(function (Category $category): void {
            $category->name = trim((string) $category->name);
            app(CategoryNameUniqueness::class)->assertAvailable($category);
        });

        static::created(function (Category $category): void {
            if ($category->user_id === null || $category->account_code === null) {
                return;
            }

            if ($category->accounts()->exists()) {
                return;
            }

            $category->user->accounts()->create([
                'category_id' => $category->getKey(),
                'code' => $category->account_code,
                'name' => $category->name,
                'type' => $category->kind,
                'is_system' => true,
            ]);
        });
    }

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'deductible_percentage' => 'integer',
            'is_reviewed' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->is_admin) {
            return $query;
        }

        return $query->where(function (Builder $categories) use ($user): void {
            $categories->whereNull('user_id')->orWhere('user_id', $user->getKey());
        });
    }
}
