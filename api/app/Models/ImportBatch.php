<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ImportBatch extends Model
{
    protected $fillable = ['user_id', 'account_id', 'original_filename', 'status', 'total_rows', 'imported_rows', 'skipped_rows', 'errors'];

    protected function casts(): array
    {
        return ['total_rows' => 'integer', 'imported_rows' => 'integer', 'skipped_rows' => 'integer', 'errors' => 'array'];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function account(): BelongsTo { return $this->belongsTo(Account::class); }
    public function transactions(): HasMany { return $this->hasMany(Transaction::class); }
}
