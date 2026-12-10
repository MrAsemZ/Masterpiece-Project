<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Suggestion extends Model
{
    protected $fillable = ['user_id', 'transaction_id', 'suggested_category_id', 'approved_category_id', 'ai_model', 'source', 'reason', 'confidence', 'status', 'approved_at'];

    protected function casts(): array
    {
        return [
            'suggested_category_id' => 'integer',
            'approved_category_id' => 'integer',
            'confidence' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function transaction(): BelongsTo { return $this->belongsTo(Transaction::class); }
    public function suggestedCategory(): BelongsTo { return $this->belongsTo(Category::class, 'suggested_category_id'); }
    public function approvedCategory(): BelongsTo { return $this->belongsTo(Category::class, 'approved_category_id'); }
}
