<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\MerchantRuleRequest;
use App\Http\Resources\Api\MerchantRuleResource;
use App\Services\Categorization\MerchantRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RuleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $owner = $request->user();
        $rules = $owner->rules()->merchantSuggestions()
            ->with(['category' => fn ($query) => $query->visibleTo($owner)])
            ->orderBy('name')->get();

        return response()->json(['data' => MerchantRuleResource::collection($rules)]);
    }

    public function store(MerchantRuleRequest $request, MerchantRules $rules): JsonResponse
    {
        $data = $request->validated();
        $rule = $rules->create($request->user(), $data['merchant'], (int) $data['category_id']);

        return response()->json(['rule' => MerchantRuleResource::make($rule)], 201);
    }

    public function update(MerchantRuleRequest $request, int $rule, MerchantRules $rules): JsonResponse
    {
        $saved = $rules->update($request->user(), $rule, $request->validated());

        return response()->json(['rule' => MerchantRuleResource::make($saved)]);
    }
}
