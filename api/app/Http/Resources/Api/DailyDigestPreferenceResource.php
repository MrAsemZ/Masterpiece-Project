<?php

namespace App\Http\Resources\Api;

use App\Services\Notifications\DailyDigestSender;
use DateTimeZone;
use Illuminate\Http\Resources\Json\JsonResource;

class DailyDigestPreferenceResource extends JsonResource
{
    public function toArray($request): array
    {
        $zone = config('rasin.daily_digest.default_timezone', 'UTC');

        return [
            'enabled' => $this->resource?->enabled ?? false,
            'timezone' => $this->resource?->timezone ?? (in_array($zone, DateTimeZone::listIdentifiers(), true) ? $zone : 'UTC'),
            'delivery_available' => DailyDigestSender::available(),
        ];
    }
}
