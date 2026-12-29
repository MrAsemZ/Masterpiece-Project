<?php

namespace App\Http\Resources\Api;

use App\Models\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if ($this->resource instanceof JournalEntry) {
            return ['type' => 'entry', 'id' => $this->id, 'date' => $this->posted_at->toDateString()];
        }

        return [
            'type' => 'transaction',
            'id' => $this->id,
            'date' => $this->transacted_at->toDateString(),
            'source' => $this->plaid_connection_id ? 'bank' : ($this->import_batch_id ? 'import' : 'other'),
            'removed' => $this->bank_feed_state === 'removed',
            'category_selected' => $this->category_id !== null,
        ];
    }
}
