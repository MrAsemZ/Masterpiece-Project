<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StripeWebhookEvent extends Model
{
    protected $fillable = [
        'stripe_event_id',
        'type',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    public static function isProcessed(string $eventId): bool
    {
        return self::where('stripe_event_id', $eventId)
            ->whereNotNull('processed_at')
            ->exists();
    }
}
