<?php

namespace App\Http\Resources\Api;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ImportBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'account_id', 'original_filename', 'status', 'total_rows', 'imported_rows', 'skipped_rows'])
            + [
                'categorized_rows' => $this->categorized_rows,
                'pending_review_count' => $this->pending_review_count,
                'row_issues' => $this->errors ?? [],
                'failure_message' => null,
            ];
    }
}
