<?php

namespace App\Services;

use App\Models\Account;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AccountHierarchy
{
    public function move(User $user, int $accountId, ?int $parentId): Account
    {
        return DB::transaction(function () use ($user, $accountId, $parentId): Account {
            $owner = User::query()->lockForUpdate()->findOrFail($user->id);
            $account = $owner->accounts()->lockForUpdate()->findOrFail($accountId);
            if ($account->parent_account_id !== $parentId) {
                $this->validateParent($owner, $account->type, $parentId, $account->id);
                $account->update(['parent_account_id' => $parentId]);
            }

            return $account;
        });
    }

    // Call under the customer lock to serialize parent changes.
    // This keeps concurrent moves from creating a loop.
    public function validateParent(User $owner, string $type, ?int $parentId, ?int $accountId = null): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = $owner->accounts()->where('type', $type)->where('is_active', true)->sharedLock()->find($parentId);
        if ($parent === null) {
            throw ValidationException::withMessages(['parent_account_id' => 'Choose an active parent account of the same type in your workspace.']);
        }
        if ($accountId === null) {
            return;
        }

        $parents = $owner->accounts()->pluck('parent_account_id', 'id');
        $visited = [];
        for ($id = $parentId; $id !== null; $id = $parents->get($id)) {
            if ((int) $id === $accountId || isset($visited[$id])) {
                throw ValidationException::withMessages(['parent_account_id' => 'Choose a parent outside this account and its subaccounts.']);
            }
            $visited[$id] = true;
        }
    }
}
