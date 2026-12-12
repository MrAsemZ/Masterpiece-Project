<?php

namespace App\Services\Categorization;

interface Categorizer
{
    /** @return array{suggested_category_id: ?int, confidence: int, reason: string, source: string, ai_model: ?string} */
    public function suggest(string $description, ?string $merchant, ?int $amountCents = null): array;
}
