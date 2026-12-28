<?php

namespace App\Services;

use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomCategoryCreator
{
    public function __construct(private AccountHierarchy $hierarchy) {}

    public function create(
        User $owner,
        string $name,
        string $kind,
        string $createdBy = 'user',
        ?int $deductiblePercentage = null,
        bool $isReviewed = true,
        ?int $parentAccountId = null,
    ): Category {
        if (! in_array($kind, ['income', 'expense', 'excluded'], true)) {
            throw ValidationException::withMessages(['kind' => 'The selected category kind is invalid.']);
        }

        if (! in_array($createdBy, ['user', 'ai'], true)) {
            throw ValidationException::withMessages(['created_by' => 'Custom categories must be created by a user or AI.']);
        }

        return DB::transaction(function () use ($owner, $name, $kind, $createdBy, $deductiblePercentage, $isReviewed, $parentAccountId): Category {
            $lockedOwner = User::query()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
            $this->hierarchy->validateParent($lockedOwner, $kind, $parentAccountId);
            $deductiblePercentage = $createdBy === 'ai' || $kind === 'excluded' || ! $isReviewed
                ? 0
                : ($deductiblePercentage ?? ($kind === 'expense' ? 100 : 0));

            if ($deductiblePercentage < 0 || $deductiblePercentage > 100) {
                throw ValidationException::withMessages(['deductible_percentage' => 'Deductible percentage must be between 0 and 100.']);
            }

            $category = Category::query()->create([
                'user_id' => $lockedOwner->getKey(),
                'name' => $name,
                'kind' => $kind,
                'deductible_percentage' => $deductiblePercentage,
                'created_by' => $createdBy,
                'is_reviewed' => $createdBy !== 'ai' && $isReviewed,
            ]);
            if ($parentAccountId !== null) {
                $category->accounts()->sole()->update(['parent_account_id' => $parentAccountId]);
            }

            return $category;
        });
    }
}
