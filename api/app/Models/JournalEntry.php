<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    protected $fillable = ['user_id', 'transaction_id', 'posted_at', 'description'];

    protected function casts(): array
    {
        return ['posted_at' => 'date'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function transaction(): BelongsTo { return $this->belongsTo(Transaction::class); }
    public function lines(): HasMany { return $this->hasMany(JournalLine::class); }
}
