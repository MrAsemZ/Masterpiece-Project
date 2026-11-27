<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_requires_business_name_and_creates_default_accounts(): void
    {
        $this->seed(CategorySeeder::class);

        $this->postJson('/register', [
            'name' => 'Alex Rivera',
            'email' => 'alex@example.test',
            'password' => 'password-12345',
            'password_confirmation' => 'password-12345',
        ])->assertUnprocessable()->assertJsonValidationErrors('business_name');

        $this->postJson('/register', [
            'name' => 'Alex Rivera',
            'business_name' => 'Rivera Studio',
            'email' => 'alex@example.test',
            'password' => 'password-12345',
            'password_confirmation' => 'password-12345',
            'is_admin' => true,
        ])->assertCreated();

        $user = User::query()->where('email', 'alex@example.test')->firstOrFail();
        $this->assertSame('Rivera Studio', $user->business_name);
        $this->assertFalse($user->is_admin);
        $this->assertGreaterThan(0, $user->accounts()->count());
    }
}
