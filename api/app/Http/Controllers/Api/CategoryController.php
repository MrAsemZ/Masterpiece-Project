<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\CategoryResource;
use App\Models\Category;
use App\Services\CustomCategoryCreator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CategoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $categories = Category::query()->visibleTo($request->user())->where('is_active', true)->orderBy('name')->get();

        return response()->json(['data' => CategoryResource::collection($categories)]);
    }

    public function store(Request $request, CustomCategoryCreator $creator): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'in:income,expense,excluded'],
            'parent_account_id' => ['sometimes', 'nullable', 'integer', 'min:1', 'prohibited_if:kind,excluded'],
        ]);
        $category = $creator->create($request->user(), $data['name'], $data['kind'], isReviewed: false,
            parentAccountId: isset($data['parent_account_id']) ? (int) $data['parent_account_id'] : null);

        return response()->json(['category' => CategoryResource::make($category)], 201);
    }

    public function update(Request $request, int $category): JsonResponse
    {
        $data = $request->validate([
            'is_reviewed' => ['required', 'boolean', 'accepted'],
            'deductible_percentage' => ['sometimes', 'integer', 'between:0,100'],
        ]);
        $confirmed = DB::transaction(function () use ($request, $category, $data): Category {
            $category = Category::query()->visibleTo($request->user())->where('is_active', true)->lockForUpdate()->findOrFail($category);
            abort_if($category->user_id === null, 403, 'System categories cannot be changed.');
            $percentage = (int) ($data['deductible_percentage'] ?? $category->deductible_percentage);
            abort_if($category->kind !== 'expense' && $percentage !== 0, 422, 'Only expense categories may have a deductible percentage.');
            abort_if($category->is_reviewed && $percentage !== $category->deductible_percentage, 409, 'This category has already been confirmed.');
            $category->update(['is_reviewed' => true, 'deductible_percentage' => $percentage]);

            return $category;
        });

        return response()->json(['category' => CategoryResource::make($confirmed)]);
    }
}
