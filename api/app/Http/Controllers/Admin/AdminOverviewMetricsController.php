<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\OverviewMetricsResource;
use App\Services\AdminOverviewMetrics;

class AdminOverviewMetricsController extends Controller
{
    public function __invoke(AdminOverviewMetrics $metrics): OverviewMetricsResource
    {
        return OverviewMetricsResource::make($metrics->collect());
    }
}
