<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CustomerPage;
use App\Http\Resources\Api\ReviewItemResource;
use App\Http\Resources\Api\TransactionResource;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\Review\ConfidenceBand;
use App\Services\Review\CustomerReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReviewQueueController extends Controller
{
    public function index(Request $request, CustomerReview $review, TransactionSuggestion $suggestions): JsonResponse
    {
        $filters = $request->validate([
            'confidence_band' => ['sometimes', 'in:low,medium,high'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$page, $counts, $updatedAt] = $review->page($request->user(), $filters);

        return response()->json(CustomerPage::make($page, ReviewItemResource::make(...))
            + [
                'counts' => $counts,
                'updated_at' => $updatedAt,
                'ai_suggestions_enabled' => $suggestions->modelQueueEnabled(),
            ]);
    }

    public function approve(Request $request, int $transaction, CustomerReview $review): JsonResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer', 'min:1']]);

        return response()->json(['transaction' => TransactionResource::make(
            $review->approve($request->user(), $transaction, (int) $data['category_id'])
        )]);
    }

    public function changeCategory(Request $request, int $transaction, CustomerReview $review): JsonResponse
    {
        $data = $request->validate(['category_id' => ['required', 'integer', 'min:1']]);

        return response()->json(['transaction' => TransactionResource::make(
            $review->changeCategory($request->user(), $transaction, (int) $data['category_id'])
        )]);
    }

    public function reject(Request $request, int $transaction, CustomerReview $review): JsonResponse
    {
        $data = $request->validate(['suggestion_id' => ['required', 'integer', 'min:1']]);

        return response()->json(['transaction' => TransactionResource::make(
            $review->reject($request->user(), $transaction, (int) $data['suggestion_id'])
        )]);
    }

    public function bulkApprove(Request $request, CustomerReview $review): JsonResponse
    {
        $data = $request->validate([
            'transaction_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'transaction_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'minimum_confidence' => ['sometimes', 'integer', 'between:80,100'],
        ]);

        return response()->json($review->bulkApprove(
            $request->user(), array_map('intval', $data['transaction_ids']),
            (int) ($data['minimum_confidence'] ?? ConfidenceBand::HIGH),
        ));
    }
}
