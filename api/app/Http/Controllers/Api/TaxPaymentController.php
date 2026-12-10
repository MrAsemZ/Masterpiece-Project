<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\TaxYearRequest;
use App\Http\Resources\Api\TaxPaymentResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaxPaymentController extends Controller
{
    public function index(TaxYearRequest $request): JsonResponse
    {
        $payments = $request->user()->taxPayments()->where('tax_year', $request->year())
            ->orderByDesc('paid_on')->orderByDesc('id')->get();

        return response()->json(['data' => TaxPaymentResource::collection($payments)]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tax_year' => ['required', 'integer', 'between:1000,9999'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'regex:/^[1-9]\d{3}-\d{2}-\d{2}$/D'],
            'amount_cents' => ['required', 'integer', 'min:1'],
        ]);
        $payment = $request->user()->taxPayments()->create($data);

        return response()->json(['payment' => TaxPaymentResource::make($payment)], 201);
    }
}
