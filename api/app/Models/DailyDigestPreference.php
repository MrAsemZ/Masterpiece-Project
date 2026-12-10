<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DailyDigestPreference extends Model
{
    protected $fillable = ['user_id', 'enabled', 'timezone', 'enabled_since'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'enabled_since' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
