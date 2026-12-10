<?php

namespace App\Services\Categorization;

use App\Models\Transaction;
use Illuminate\Support\Collection;

class TransactionSuggestion
{
    public function __construct(private Categorizer $categorizer, private MerchantRules $rules) {}

    public function attributes(Transaction $transaction, Collection $merchantCategories): array
    {
        $match = $this->rules->normalize($transaction->merchant ?? $transaction->description);
        $categoryId = $merchantCategories->get($match);

        return $categoryId === null
            ? $this->categorizer->suggest($transaction->description, $transaction->merchant)
            : [
                'suggested_category_id' => $categoryId,
                'confidence' => 100,
                'reason' => 'Matched your merchant rule.',
                'source' => 'rule',
                'ai_model' => 'merchant-rules',
            ];
    }
}
