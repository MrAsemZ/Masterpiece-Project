<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class SuspendedUserTest extends TestCase
{
    use RefreshDatabase;

    public function test_suspended_user_cannot_log_in_or_use_the_api(): void
    {
        $user = User::factory()->create(['password' => 'password-12345']);
        $user->forceFill(['suspended_at' => now()])->save();

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'password-12345',
        ])->assertForbidden();

        $this->withHeader('Origin', 'http://localhost:5173')->actingAs($user, 'web');
        $this->getJson('/api/user')->assertForbidden();
    }

    public function test_closed_user_cannot_log_in(): void
    {
        $user = User::factory()->create(['password' => 'password-12345']);
        $user->forceFill(['anonymized_at' => now()])->save();

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'password-12345',
        ])->assertForbidden()->assertJsonPath('message', 'This account is closed.');
    }

    public function test_suspended_customer_can_refresh_csrf_and_log_out(): void
    {
        $user = User::factory()->create(['suspended_at' => now()]);
        $this->actingAs($user, 'web')->withHeader('Origin', 'http://localhost:5173');

        $this->getJson('/api/user')->assertForbidden()->assertJsonPath('code', 'account_suspended');
        $this->getJson('/sanctum/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
        $this->postJson('/logout')->assertNoContent();
        $this->assertGuest('web');
    }

    public function test_closed_user_existing_session_is_blocked_on_next_request(): void
    {
        $user = User::factory()->create(['password' => 'password-12345']);
        $this->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'password-12345',
        ])->assertSuccessful();

        $user->forceFill(['anonymized_at' => now()])->save();
        Auth::forgetGuards();

        $this->getJson('/api/user')
            ->assertForbidden()
            ->assertJsonPath('message', 'This account is closed.');
    }
}
