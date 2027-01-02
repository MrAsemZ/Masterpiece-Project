<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CustomerPage;
use App\Http\Resources\Api\ReviewItemResource;
use App\Http\Resources\Api\TransactionResource;
use App\Services\Categorization\TransactionSuggestion;
use App\Services\Review\ConfidenceBand;
use App\Services\Review\CustomerReview;
use App\Services\Review\ReviewResolution;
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
            'merchant' => ['sometimes', 'string', 'max:255', 'prohibits:bulk_eligible,resolution'],
            'account_id' => ['sometimes', 'integer', 'min:1'],
            'resolution' => ['sometimes', 'in:reconciliation,excluded', 'prohibits:bulk_eligible,confidence_band,source'],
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
        $data = $request->validate([
            'category_id' => ['required', 'integer', 'min:1'],
            'revision' => ['sometimes', 'string', 'size:64'],
        ]);

        return response()->json(['transaction' => TransactionResource::make(
            $review->changeCategory($request->user(), $transaction, (int) $data['category_id'], $data['revision'] ?? null)
        )]);
    }

    public function categorizePurchases(Request $request, CustomerReview $review): JsonResponse
    {
        $data = $request->validate([
            'transaction_ids' => ['required', 'array', 'list', 'min:2', 'max:100'],
            'transaction_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'category_id' => ['required', 'integer', 'min:1'],
            'expected' => ['required', 'array', 'min:2', 'max:100'],
            'expected.*' => ['required', 'string', 'size:64'],
            'approve' => ['sometimes', 'boolean'],
        ]);
        abort_if(array_diff($data['transaction_ids'], array_keys($data['expected']))
            || count($data['transaction_ids']) !== count($data['expected']), 422, 'Review all selected transactions again.');

        $approve = (bool) ($data['approve'] ?? false);
        $ids = $review->categorizePurchases(
            $request->user(), array_map('intval', $data['transaction_ids']), (int) $data['category_id'], $data['expected'], $approve,
        );

        return response()->json($approve
            ? ['approved_transaction_ids' => $ids, 'skipped_transaction_ids' => []]
            : ['updated_transaction_ids' => $ids]);
    }

    public function resolve(Request $request, int $transaction, ReviewResolution $resolutions): JsonResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:duplicate,match_existing,zero_amount,reconciliation,restore,change_source,record_refund'],
            'revision' => ['required', 'string', 'size:64'],
            'account_id' => ['required_if:action,change_source', 'integer', 'min:1'],
            'duplicate_of_transaction_id' => ['required_if:action,duplicate,match_existing', 'integer', 'min:1'],
            'original_purchase_id' => ['required_if:action,record_refund', 'integer', 'min:1'],
        ]);

        return response()->json(['transaction' => TransactionResource::make(
            $resolutions->resolve($request->user(), $transaction, $data)
        )]);
    }

    public function reconcileMany(Request $request, ReviewResolution $resolutions): JsonResponse
    {
        $data = $request->validate([
            'transaction_ids' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'transaction_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'expected' => ['required', 'array', 'min:1', 'max:100'],
            'expected.*' => ['required', 'string', 'size:64'],
        ]);
        abort_if(array_diff($data['transaction_ids'], array_keys($data['expected']))
            || count($data['transaction_ids']) !== count($data['expected']), 422, 'Review all selected transactions again.');

        return response()->json(['moved_transaction_ids' => $resolutions->reconcileMany(
            $request->user(), array_map('intval', $data['transaction_ids']), $data['expected'],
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
