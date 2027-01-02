<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class AccountEmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_signup_sends_an_expiring_link_and_keeps_the_workspace_available(): void
    {
        Notification::fake();
        $user = $this->registerCustomer();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.email_verification_available', true);
        $this->getJson('/api/accounts')->assertOk();
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);

        $link = Notification::sent($user, VerifyEmail::class)->sole()->toMail($user)->actionUrl;
        $this->assertStringStartsWith(rtrim(config('app.url'), '/').'/email/verify/', $link);
        $location = rtrim(config('rasin.frontend_url'), '/').'/app/profile?email_verification=complete#account-details';
        $this->get($link)->assertRedirect($location)->assertHeader('Referrer-Policy', 'no-referrer');
        $verifiedAt = $user->fresh()->email_verified_at;
        $this->assertNotNull($verifiedAt);
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.email_verified', true);
        $this->travel(1)->seconds();
        $this->get($link)->assertRedirect($location);
        $this->assertTrue($verifiedAt->equalTo($user->fresh()->email_verified_at));
        $this->postJson('/api/profile/email-verification')->assertOk()->assertExactJson(['verified' => true]);
        Notification::assertSentToTimes($user, VerifyEmail::class, 1);
    }

    public function test_only_the_matching_session_can_use_a_valid_link(): void
    {
        $user = User::factory()->unverified()->create();
        $other = User::factory()->unverified()->create();
        $link = $this->signedLink($user);
        $origin = rtrim(config('rasin.frontend_url'), '/');
        $invalid = $origin.'/app/profile?email_verification=invalid#account-details';

        $this->get($link)->assertRedirect($origin.'/login?email_verification=signin');
        $this->postJson('/api/profile/email-verification')->assertUnauthorized();
        $this->actingAs($other, 'web')->get($link)->assertRedirect($invalid);
        $this->actingAs($user, 'web')->get($link.'&changed=1')->assertRedirect($invalid);
        $this->travel(61)->minutes();
        $this->get($link)->assertRedirect($invalid);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertNull($other->fresh()->email_verified_at);
    }

    public function test_resending_is_throttled_and_keeps_the_login_email_as_the_recipient(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create();
        $this->actingAs($user, 'web');
        for ($attempt = 0; $attempt < 6; $attempt++) {
            $this->postJson('/api/profile/email-verification', ['email' => 'other@example.test'])->assertAccepted()
                ->assertExactJson(['verified' => false]);
        }
        $this->postJson('/api/profile/email-verification')->assertTooManyRequests();
        Notification::assertSentToTimes($user, VerifyEmail::class, 6);
        Notification::assertCount(6);
    }

    public function test_signup_succeeds_when_delivery_is_unavailable(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();
        $this->registerCustomer();

        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.email_verified', false)
            ->assertJsonPath('user.email_verification_available', false);
        $this->postJson('/api/profile/email-verification')->assertStatus(503);
        Notification::assertNothingSent();
    }

    private function registerCustomer(): User
    {
        $password = Str::random(30);
        $email = fake()->unique()->safeEmail();
        $this->postJson('/register', [
            'name' => 'Test Customer', 'business_name' => 'Test Studio', 'email' => $email,
            'password' => $password, 'password_confirmation' => $password,
        ])->assertCreated();

        return User::query()->where('email', $email)->sole();
    }

    private function signedLink(User $user): string
    {
        return URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($user->getEmailForVerification()),
        ], absolute: false);
    }
}
