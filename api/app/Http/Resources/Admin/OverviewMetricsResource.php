<?php

namespace App\Http\Resources\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OverviewMetricsResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $emptySeries = ['label' => '', 'values' => []];

        return [
            ...$this->resource,
            'trends' => array_fill_keys(['users', 'paying_users', 'mrr', 'signups'], $emptySeries),
        ];
    }
}
