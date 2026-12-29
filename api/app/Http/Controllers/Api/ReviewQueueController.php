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
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
            'source' => ['sometimes', 'in:ai,rule,none'],
            'confidence_band' => ['sometimes', 'in:low,medium,high'],
            'bulk_eligible' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        [$page, $counts, $updatedAt, $sources] = $review->page($request->user(), $filters);

        return response()->json(CustomerPage::make($page, ReviewItemResource::make(...))
            + [
                'counts' => $counts,
                'source_counts' => $sources,
                'updated_at' => $updatedAt,
                'ai_suggestions_enabled' => $suggestions->modelQueueEnabled(),
            ]);
    }

    public function suggest(Request $request, int $transaction, TransactionSuggestion $suggestions): JsonResponse
    {
        $data = $request->validate(['revision' => ['required', 'string', 'size:64']]);
        $suggestions->retry($request->user(), $transaction, $data['revision']);

        return response()->json(['queued' => true], 202);
    }

    public function approve(Request $request, int $transaction, CustomerReview $review): JsonResponse
    {
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'min:1'],
            'revision' => ['required', 'string', 'size:64'],
        ]);

        return response()->json(['transaction' => TransactionResource::make(
            $review->approve($request->user(), $transaction, (int) $data['category_id'], $data['revision'])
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
            'expected' => ['required', 'array', 'min:1', 'max:100'],
            'expected.*' => ['array:revision,category_id'],
            'expected.*.revision' => ['required', 'string', 'size:64'],
            'expected.*.category_id' => ['present', 'nullable', 'integer', 'min:1'],
            'minimum_confidence' => ['sometimes', 'integer', 'between:80,100'],
        ]);

        if (array_diff($data['transaction_ids'], array_keys($data['expected']))
            || count($data['expected']) !== count($data['transaction_ids'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['expected' => 'Review all selected transactions again.']);
        }

        return response()->json($review->bulkApprove(
            $request->user(), array_map('intval', $data['transaction_ids']),
            (int) ($data['minimum_confidence'] ?? ConfidenceBand::HIGH), $data['expected'],
        ));
    }
}
