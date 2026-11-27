<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Suggestion;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AdminAiAccuracyController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        app(AuditLogger::class)->log(
            'admin.read.ai_accuracy', actor: 'admin', actorId: (int) $request->user()->getKey(), request: $request
        );

        $approved = Suggestion::query()
            ->where('status', 'approved')
            ->get(['suggested_category_id', 'approved_category_id', 'ai_model', 'confidence']);

        $overall = $this->summarize($approved);
        $byModel = $approved->groupBy(fn (Suggestion $suggestion) => $suggestion->ai_model ?: 'unknown')
            ->map(fn (Collection $items) => $this->summarize($items));

        $buckets = [
            '0-49' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 0 && $item->confidence <= 49),
            '50-69' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 50 && $item->confidence <= 69),
            '70-89' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 70 && $item->confidence <= 89),
            '90-100' => $approved->filter(fn (Suggestion $item) => $item->confidence >= 90 && $item->confidence <= 100),
        ];

        return response()->json([
            'overall' => $overall,
            'by_ai_model' => $byModel,
            'by_confidence_bucket' => collect($buckets)->map(fn (Collection $items) => $this->summarize($items)),
        ]);
    }

    /** @param Collection<int, Suggestion> $suggestions @return array{approved:int, approved_without_category_change:int, accuracy_percentage:float} */
    private function summarize(Collection $suggestions): array
    {
        $count = $suggestions->count();
        $unchanged = $suggestions->filter(fn (Suggestion $suggestion) =>
            $suggestion->suggested_category_id === $suggestion->approved_category_id
        )->count();

        return [
            'approved' => $count,
            'approved_without_category_change' => $unchanged,
            'accuracy_percentage' => $count === 0 ? 0.0 : round(($unchanged / $count) * 100, 2),
        ];
    }
}
