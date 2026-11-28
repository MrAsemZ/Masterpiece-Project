<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    protected $table = 'audit_log';

    public $timestamps = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSearchUser(Builder $query, string $term): Builder
    {
        return $query->whereHas('user', function (Builder $userQuery) use ($term): void {
            $userQuery->where(function (Builder $searchQuery) use ($term): void {
                $searchQuery->where('name', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%");
            });
        });
    }

    public function scopeBetween(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from, fn (Builder $query): Builder => $query->where('created_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($to, fn (Builder $query): Builder => $query->where('created_at', '<=', Carbon::parse($to)->endOfDay()));
    }

    protected $fillable = [
        'user_id', 'actor', 'actor_id', 'acting_as_admin_id', 'action',
        'subject_type', 'subject_id', 'before_values', 'after_values',
        'ip', 'user_agent', 'request_id', 'created_at',
    ];

    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
