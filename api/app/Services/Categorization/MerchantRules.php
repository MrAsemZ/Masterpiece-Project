<?php

namespace App\Services\Categorization;

use App\Models\Category;
use App\Models\Rule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class MerchantRules
{
    public function create(User $user, string $merchant, int $categoryId): Rule
    {
        return DB::transaction(function () use ($user, $merchant, $categoryId): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $category = Category::query()->visibleTo($owner)->where('is_active', true)->findOrFail($categoryId);
            $match = $this->normalize($merchant);
            abort_if($owner->rules()->where('conditions->match', $match)->exists(), 409, 'A rule already exists for this merchant.');

            return $owner->rules()->create([
                'name' => $merchant,
                'category_id' => $category->id,
                'conditions' => ['merchant' => $merchant, 'match' => $match],
                'is_active' => true,
            ]);
        });
    }

    /** @return Collection<string, int> */
    public function categoriesFor(User $user): Collection
    {
        return $user->rules()->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->visibleTo($user)->where('is_active', true))
            ->get()
            ->filter(fn (Rule $rule) => isset($rule->conditions['match']))
            ->mapWithKeys(fn (Rule $rule) => [$rule->conditions['match'] => (int) $rule->category_id]);
    }

    public function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));
    }
}
