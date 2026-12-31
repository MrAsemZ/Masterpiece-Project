<?php

namespace App\Services\Categorization;

use App\Models\Category;
use App\Models\Rule;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MerchantRules
{
    public function create(User $user, string $merchant, int $categoryId): Rule
    {
        return DB::transaction(function () use ($user, $merchant, $categoryId): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $category = $this->availableCategory($owner, $categoryId);
            $conditions = $this->merchantConditions($owner, $merchant);

            return $owner->rules()->create([
                'name' => $conditions['merchant'],
                'category_id' => $category->id,
                'conditions' => $conditions,
                'is_active' => true,
            ])->setRelation('category', $category);
        });
    }

    public function update(User $user, int $id, array $input): Rule
    {
        return DB::transaction(function () use ($user, $id, $input): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $rule = $owner->rules()->merchantSuggestions()->lockForUpdate()->findOrFail($id);
            $changes = [];
            if (isset($input['merchant'])) {
                $conditions = $this->merchantConditions($owner, $input['merchant'], except: $rule->id);
                $changes += ['name' => $conditions['merchant'], 'conditions' => $conditions];
            }
            if (isset($input['category_id']) || ($input['enabled'] ?? false)) {
                $changes['category_id'] = $this->availableCategory($owner, (int) ($input['category_id'] ?? $rule->category_id))->id;
            }
            if (array_key_exists('enabled', $input)) {
                $changes['is_active'] = (bool) $input['enabled'];
            }
            $rule->update($changes);

            return $rule->load(['category' => fn ($query) => $query->visibleTo($owner)]);
        });
    }

    /** @return Collection<string, array{category_id: int, kind: string}> */
    public function categoriesFor(User $user): Collection
    {
        return $user->rules()->merchantSuggestions()->where('is_active', true)
            ->whereHas('category', fn ($query) => $query->visibleTo($user)->where('is_active', true))
            ->with('category:id,kind')
            ->get()
            ->filter(fn (Rule $rule) => isset($rule->conditions['match']) && $rule->category !== null)
            ->mapWithKeys(fn (Rule $rule) => [$rule->conditions['match'] => [
                'category_id' => (int) $rule->category_id, 'kind' => $rule->category->kind,
            ]]);
    }

    public function normalize(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $value) ?? ''));
    }

    private function availableCategory(User $user, int $categoryId): Category
    {
        return Category::query()->visibleTo($user)->where('is_active', true)->findOrFail($categoryId);
    }

    private function merchantConditions(User $owner, string $merchant, ?int $except = null): array
    {
        $match = $this->normalize($merchant);
        if ($match === '') {
            throw ValidationException::withMessages(['merchant' => 'Enter the merchant name or bank description.']);
        }
        $duplicates = $owner->rules()->merchantSuggestions()->where('conditions->match', $match)
            ->when($except, fn ($query) => $query->where('id', '!=', $except));
        abort_if($duplicates->exists(), 409, 'A rule already exists for this merchant.');

        return ['merchant' => trim($merchant), 'match' => $match];
    }
}
