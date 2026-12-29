<?php

namespace App\Services;

use App\Models\Account;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManualAccounts
{
    public function __construct(private AccountHierarchy $hierarchy) {}

    public function create(User $user, array $data): Account
    {
        try {
            return DB::transaction(function () use ($user, $data) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $parentId = isset($data['parent_account_id']) ? (int) $data['parent_account_id'] : null;
                $this->hierarchy->validateParent($user, $data['type'], $parentId);
                if ($parentId === null) {
                    unset($data['parent_account_id']);
                }
                $data['code'] ??= $this->nextCode($user, $data['type']);

                return $user->accounts()->create($data + ['is_active' => true, 'is_system' => false]);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'This account code is already in use.']);
        }
    }

    // Allocate inside the customer lock, including codes held by archived accounts.
    // Starter, category and connected accounts keep their existing codes.
    private function nextCode(User $user, string $type): string
    {
        $used = $user->accounts()->pluck('code')->flip();
        $base = match ($type) {
            'asset' => 1100,
            'liability' => 2100,
            'equity' => 3100,
        };
        for ($code = $base; $code < $base + 900; $code++) {
            if (! $used->has($code)) {
                return (string) $code;
            }
        }

        throw ValidationException::withMessages(['code' => 'Choose an unused account code under Advanced.']);
    }

    public function update(User $user, int $id, array $data): Account
    {
        return DB::transaction(function () use ($user, $id, $data) {
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $account = $user->accounts()->lockForUpdate()->findOrFail($id);
            abort_unless($account->isManual(), 403, 'Only manual accounts can be edited here.');

            if (isset($data['is_active']) && ! $data['is_active'] && $account->is_active) {
                $pending = $user->transactions()->availableForReview()->where('account_id', $id)->exists();
                abort_if($pending, 409, 'Review pending transactions before archiving this account.');
                $children = $user->accounts()->where('parent_account_id', $id)->where('is_active', true)->exists();
                abort_if($children, 409, 'Move or archive active subaccounts before archiving this account.');
            }

            $account->fill($data);
            if ($account->isDirty()) {
                $account->save();
            }

            return $account;
        });
    }
}
