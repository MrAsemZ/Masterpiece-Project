<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Suggestion;
use App\Services\AiAccuracy;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class AdminAiAccuracyController extends Controller
{
    public function __invoke(AiAccuracy $accuracy): JsonResponse
    {
        $approved = $accuracy->approvedSuggestions();

        $sources = $approved->groupBy(fn (Suggestion $item) => match (true) {
            $item->suggested_category_id === null => 'No proposal',
            $item->ai_model === 'merchant-rules' => 'Merchant rules',
            $item->ai_model === 'keyword-rules' => 'Keyword rules',
            default => 'Other models',
        })->map(fn (Collection $items) => $accuracy->summarize($items));

        $overall = $accuracy->summarize($approved);
        $byModel = $approved->groupBy(fn (Suggestion $suggestion) => $suggestion->ai_model ?: 'unknown')
            ->map(fn (Collection $items) => $accuracy->summarize($items));

        $buckets = [
            '0-49' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 0 && $item->confidence <= 49),
            '50-69' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 50 && $item->confidence <= 69),
            '70-89' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 70 && $item->confidence <= 89),
            '90-100' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 90 && $item->confidence <= 100),
        ];

        return response()->json([
            'by_source' => $sources,
            'overall' => $overall,
            'by_ai_model' => $byModel,
            'by_confidence_bucket' => collect($buckets)->map(fn (Collection $items) => $accuracy->summarize($items)),
        ]);
    }

}
