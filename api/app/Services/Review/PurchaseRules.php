<?php

namespace App\Services\Review;

use App\Models\Category;
use App\Models\Rule;
use App\Models\User;
use App\Services\Categorization\MerchantRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseRules
{
    public const MINIMUM_AI_CONFIDENCE = 85;

    public const DEFAULT_AI_CONFIDENCE = 95;

    public function __construct(private MerchantRules $merchants) {}

    public function create(User $user, array $input): Rule
    {
        return DB::transaction(function () use ($user, $input): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            [$attributes, $category] = $this->definition($owner, $input);

            return $owner->rules()->create($attributes)->setRelation('category', $category);
        });
    }

    public function edit(User $user, int $id, array $input): Rule
    {
        return DB::transaction(function () use ($user, $id, $input): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $rule = $owner->rules()->purchaseAutomation()->lockForUpdate()->findOrFail($id);
            [$attributes, $category] = $this->definition($owner, $input, except: $id);
            $rule->update($attributes);

            return $rule->setRelation('category', $category);
        });
    }

    private function definition(User $owner, array $input, ?int $except = null): array
    {
        $kind = $input['kind'];
        $conditions = ['auto_approval' => $kind];
        $categories = Category::query()->visibleTo($owner)->where('is_active', true)
            ->where('is_reviewed', true)->where('kind', 'expense');
        $duplicates = $owner->rules()->purchaseAutomation()
            ->when($except, fn ($query) => $query->where('id', '!=', $except));
        if (in_array($kind, ['ai_category', 'meals'], true)) {
            $categories->whereNull('user_id');
            $category = $kind === 'meals' ? $categories->where('name', 'Meals')->firstOrFail()
                : $categories->findOrFail($input['category_id']);
            $minimum = (int) ($input['minimum_confidence'] ?? self::DEFAULT_AI_CONFIDENCE);
            $conditions['minimum_confidence'] = $minimum;
            $name = $category->name.' at '.$minimum.'% or higher';
            $duplicates->whereIn('conditions->auto_approval', ['ai_category', 'meals'])->where('category_id', $category->id);
        } else {
            $name = trim($input['merchant']);
            $match = $this->merchants->normalize($name);
            if ($match === '') {
                throw ValidationException::withMessages(['merchant' => 'Enter the merchant name.']);
            }
            $category = $categories->findOrFail($input['category_id']);
            $amount = (int) $input['amount_cents'];
            $conditions += ['merchant' => $name, 'merchant_match' => $match, 'amount_cents' => $amount];
            $duplicates->whereIn('conditions->auto_approval', ['exact', 'recurring'])
                ->where('conditions->merchant_match', $match)->where('conditions->amount_cents', $amount);
        }
        abort_if($duplicates->exists(), 409, 'A rule with these conditions already exists. Edit the existing rule.');

        return [
            ['name' => $name, 'category_id' => $category->id, 'conditions' => $conditions, 'is_active' => false],
            $category,
        ];
    }

    public function setEnabled(User $user, int $id, bool $enabled): Rule
    {
        return DB::transaction(function () use ($user, $id, $enabled): Rule {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $rule = $owner->rules()->purchaseAutomation()->with('category')->lockForUpdate()->findOrFail($id);
            if ($rule->is_active === $enabled) {
                return $rule;
            }
            $conditions = $rule->conditions;
            if ($enabled) {
                abort_unless($rule->category?->is_active && $rule->category->is_reviewed, 409,
                    'Choose an active, reviewed category before enabling a rule.');
                $conditions['first_purchase_date'] = now('UTC')->addDay()->toDateString();
                $conditions['after_transaction_id'] = (int) $owner->transactions()->max('id');
            }
            $rule->update(['is_active' => $enabled, 'conditions' => $conditions]);

            return $rule;
        });
    }
}
