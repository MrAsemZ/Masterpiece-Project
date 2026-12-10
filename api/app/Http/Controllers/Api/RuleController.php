<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\MerchantRuleResource;
use App\Services\Categorization\MerchantRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RuleController extends Controller
{
    public function store(Request $request, MerchantRules $rules): JsonResponse
    {
        $data = $request->validate([
            'merchant' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', 'min:1'],
        ]);
        $rule = $rules->create($request->user(), $data['merchant'], (int) $data['category_id']);

        return response()->json(['rule' => MerchantRuleResource::make($rule)], 201);
    }
}
