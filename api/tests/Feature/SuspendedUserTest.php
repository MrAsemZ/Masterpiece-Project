<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
