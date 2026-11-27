<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Validation\ValidationException;

class CategoryAccountCodeAllocator
{
    public function next(int $userId, string $kind): ?string
    {
        if ($kind === 'excluded') {
            return null;
        }

        [$first, $last] = $kind === 'income' ? [4000, 4999] : [5000, 6999];
        $used = Account::query()
            ->where('user_id', $userId)
            ->whereBetween('code', [(string) $first, (string) $last])
            ->pluck('code')
            ->map(fn ($code) => (string) $code)
            ->flip();

        for ($code = $first; $code <= $last; $code++) {
            if (! $used->has((string) $code)) {
                return (string) $code;
            }
        }

        throw ValidationException::withMessages(['name' => 'No account codes remain for this category kind.']);
    }
}
