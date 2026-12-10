<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TransactionIndexRequest;
use App\Http\Resources\Api\CustomerPage;
use App\Http\Resources\Api\TransactionResource;
use App\Services\CustomerTransactions;
use Illuminate\Http\JsonResponse;

class TransactionController extends Controller
{
    public function index(TransactionIndexRequest $request, CustomerTransactions $transactions): JsonResponse
    {
        return response()->json(CustomerPage::make(
            $transactions->page($request->user(), $request->validated()), TransactionResource::make(...)
        ));
    }
}
