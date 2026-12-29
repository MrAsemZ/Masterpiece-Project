<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PurchaseRuleRequest;
use App\Http\Resources\Api\PurchaseRuleResource;
use App\Services\Review\PurchaseRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PurchaseRuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rules = $request->user()->rules()->purchaseAutomation()->with('category')->latest('id')->get();

        return response()->json(['data' => PurchaseRuleResource::collection($rules)]);
    }

    public function store(PurchaseRuleRequest $request, PurchaseRules $rules): JsonResponse
    {
        return response()->json(['rule' => PurchaseRuleResource::make($rules->create($request->user(), $request->validated()))], 201);
    }

    public function update(PurchaseRuleRequest $request, int $rule, PurchaseRules $rules): JsonResponse
    {
        $saved = $request->has('kind') ? $rules->edit($request->user(), $rule, $request->validated())
            : $rules->setEnabled($request->user(), $rule, $request->boolean('enabled'));

        return response()->json(['rule' => PurchaseRuleResource::make($saved)]);
    }
}
