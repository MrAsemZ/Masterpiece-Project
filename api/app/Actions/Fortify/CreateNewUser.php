<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Models\Account;
use App\Models\Category;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'business_name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'password' => $this->passwordRules(),
        ])->validate();

        return DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => $input['name'],
                'business_name' => $input['business_name'],
                'email' => $input['email'],
                'password' => Hash::make($input['password']),
            ]);

            foreach ([
                ['code' => '1000', 'name' => 'Business Checking', 'type' => 'asset'],
                ['code' => '2000', 'name' => 'Business Credit Card', 'type' => 'liability'],
                ['code' => '3000', 'name' => "Owner's equity", 'type' => 'equity'],
            ] as $account) {
                $user->accounts()->create($account + ['is_system' => true]);
            }

            Category::query()->whereNull('user_id')->whereNotNull('account_code')->orderBy('id')->get()->each(function (Category $category) use ($user): void {
                $user->accounts()->create([
                    'category_id' => $category->getKey(),
                    'code' => $category->account_code,
                    'name' => $category->name,
                    'type' => $category->kind === 'income' ? 'income' : 'expense',
                    'is_system' => true,
                ]);
            });

            return $user;
        });
    }
}
