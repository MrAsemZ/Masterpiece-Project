<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StripeWebhookEvent extends Model
{
    protected $fillable = [
        'stripe_event_id',
        'type',
        'payload',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public static function markProcessed(string $eventId): void
    {
        self::where('stripe_event_id', $eventId)->update(['processed_at' => now()]);
    }

    public static function isProcessed(string $eventId): bool
    {
        return self::where('stripe_event_id', $eventId)
            ->whereNotNull('processed_at')
            ->exists();
    }
}