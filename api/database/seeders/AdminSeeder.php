<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;

class AdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $email = trim((string) config('rasin.admin_email', ''));

        if ($email === '') {
            return;
        }

        $user = User::query()->where('email', $email)->first();

        if (! $user) {
            $password = (string) config('rasin.admin_password', '');

            if ($password === '') {
                throw new InvalidArgumentException('ADMIN_PASSWORD is required to create the configured admin account.');
            }

            $user = User::create([
                'name' => 'Rasin Admin',
                'business_name' => 'Rasin',
                'email' => $email,
                'password' => Hash::make($password),
            ]);
        }

        if (! $user->is_admin) {
            $user->forceFill(['is_admin' => true])->save();
        }
    }
}
