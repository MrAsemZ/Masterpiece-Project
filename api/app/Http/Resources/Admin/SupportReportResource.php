<?php

namespace App\Http\Resources\Admin;

use App\Models\SupportReport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupportReportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'reply_email', 'page', 'attempted_action', 'description', 'status', 'created_at']) + [
            'page_title' => SupportReport::PAGES[$this->page],
            'context' => $this->when($request->route('supportReport') !== null, fn () => $this->context),
            'reporter' => $this->whenLoaded('reporter', fn () => $this->reporter?->only(['id', 'name'])),
        ];
    }
}
