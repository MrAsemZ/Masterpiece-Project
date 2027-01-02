<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SmsOtpTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+12025550123';

    private const PROVIDER_SID = 'VE00000000000000000000000000000000';

    public function test_enrollment_requires_password_and_provider_approval_before_storing_phone(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID, 'status' => 'pending'], 201),
            'https://verify.twilio.com/v2/Services/*/VerificationCheck' => Http::sequence()
                ->push(['status' => 'pending'])
                ->push(['status' => 'approved']),
        ]);
        $customer = User::factory()->create();
        $this->actingAs($customer)->withHeader('Origin', 'http://localhost:5173');

        $this->getJson('/api/security/sms')
            ->assertOk()->assertExactJson(['available' => true, 'enrolled' => false, 'masked_phone' => null]);
        $this->postJson('/api/security/sms/start', ['phone' => self::PHONE, 'current_password' => 'wrong'])
            ->assertUnprocessable();
        Http::assertNothingSent();
        $this->postJson('/api/security/sms/start', ['phone' => self::PHONE, 'current_password' => 'password'])
            ->assertAccepted();
        $this->assertNull($customer->fresh()->sms_phone);

        $this->postJson('/api/security/sms/confirm', ['code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->assertNull($customer->fresh()->sms_phone);
        $this->postJson('/api/security/sms/confirm', ['code' => '012345'])
            ->assertOk()->assertExactJson(['available' => true, 'enrolled' => true, 'masked_phone' => '•••• 0123']);

        $customer->refresh();
        $this->assertSame(self::PHONE, $customer->sms_phone);
        $this->assertNotSame(self::PHONE, $customer->getRawOriginal('sms_phone'));
        $this->assertNotNull($customer->sms_phone_verified_at);
        $this->assertArrayNotHasKey('sms_phone', $customer->toArray());
        $this->assertFalse(AuditLog::query()->where('user_id', $customer->id)
            ->get()->contains(fn ($event) => array_key_exists('sms_phone', $event->after_values ?? [])));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/VerificationCheck')
            && $request['VerificationSid'] === self::PROVIDER_SID && $request['Code'] === '012345');
        $this->postJson('/api/security/sms/confirm', ['code' => '012345'])->assertConflict();
    }

    public function test_enrolled_login_requires_otp_before_creating_a_session(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID], 201),
            'https://verify.twilio.com/v2/Services/*/VerificationCheck' => Http::sequence()
                ->push(['status' => 'pending'])
                ->push(['status' => 'approved']),
        ]);
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);
        $this->withHeader('Origin', 'http://localhost:5173')->withCredentials();

        $this->postJson('/login', ['email' => $customer->email, 'password' => 'wrong'])
            ->assertUnprocessable();
        Http::assertNothingSent();
        $challenge = $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertAccepted()->assertExactJson(['otp_required' => true, 'masked_phone' => '•••• 0123']);
        $challengeSession = $this->carrySession($challenge);
        $this->getJson('/api/user')->assertUnauthorized();
        $this->assertFalse(AuditLog::query()->where('action', 'auth.login')->where('user_id', $customer->id)->exists());

        $this->post('/login/sms-otp', ['code' => '000000'])
            ->assertUnprocessable()->assertJsonValidationErrors('code')->assertSessionMissing('_old_input.code');
        $this->getJson('/api/user')->assertUnauthorized();
        $verified = $this->postJson('/login/sms-otp', ['code' => '012345'])->assertNoContent();
        $this->assertTrue($challengeSession !== $this->carrySession($verified), 'OTP approval should rotate the session.');
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $customer->id);
        $this->assertTrue(AuditLog::query()->where('action', 'auth.login')->where('user_id', $customer->id)->exists());

        $this->carrySession($this->postJson('/logout')->assertNoContent());
        $this->postJson('/login/sms-otp', ['code' => '012345'])->assertConflict();
        $this->getJson('/api/user')->assertUnauthorized();
    }

    public function test_sms_unavailable_does_not_bypass_enrolled_login(): void
    {
        config(['rasin.sms.provider' => 'twilio', 'rasin.sms.auth_token' => '']);
        Http::preventStrayRequests();
        Http::fake();
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);
        $legacy = User::factory()->create();
        $this->withHeader('Origin', 'http://localhost:5173');

        $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertServiceUnavailable();
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/login', ['email' => $legacy->email, 'password' => 'password'])->assertSuccessful();
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $legacy->id);
        Http::assertNothingSent();
    }

    public function test_infobip_confirms_enrollment_and_requires_a_fresh_code_for_sign_in(): void
    {
        $this->configureInfobip();
        $base = 'https://example.api.infobip.com/2fa/2';
        Http::fake([
            $base.'/pin?ncNeeded=false' => Http::sequence()
                ->push(['pinId' => 'enrollment-pin', 'smsStatus' => 'MESSAGE_SENT'])
                ->push(['pinId' => 'login-pin', 'smsStatus' => 'MESSAGE_SENT']),
            $base.'/pin/enrollment-pin/verify' => Http::response(['verified' => true]),
            $base.'/pin/login-pin/verify' => Http::sequence()
                ->push(['verified' => false])
                ->push(['verified' => true]),
        ]);
        $customer = User::factory()->create();
        $this->withHeader('Origin', 'http://localhost:5173')->withCredentials();
        $this->carrySession($this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertOk());
        $this->getJson('/api/security/sms')->assertOk()->assertJsonPath('available', true);

        $this->postJson('/api/security/sms/start', ['phone' => self::PHONE, 'current_password' => 'password'])
            ->assertAccepted();
        $this->postJson('/api/security/sms/confirm', ['code' => '012345'])
            ->assertOk()->assertJsonPath('enrolled', true);
        $this->assertSame(self::PHONE, $customer->fresh()->sms_phone);

        $this->carrySession($this->postJson('/logout')->assertNoContent());
        $this->carrySession($this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])
            ->assertAccepted()->assertJsonPath('otp_required', true));
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/login/sms-otp', ['code' => '000000'])->assertUnprocessable()->assertJsonValidationErrors('code');
        $this->getJson('/api/user')->assertUnauthorized();
        $this->carrySession($this->postJson('/login/sms-otp', ['code' => '123456'])->assertNoContent());
        $this->getJson('/api/user')->assertOk()->assertJsonPath('user.id', $customer->id);

        Http::assertSent(fn (Request $request) => $request->url() === $base.'/pin?ncNeeded=false'
            && $request->hasHeader('Authorization', 'App fixture-provider')
            && $request['to'] === '12025550123'
            && $request['applicationId'] === 'fixture-app'
            && $request['messageId'] === 'fixture-message'
            && $request['from'] === 'InfoSMS');
        Http::assertSent(fn (Request $request) => $request->url() === $base.'/pin/login-pin/verify'
            && $request['pin'] === '123456');
        Http::assertSentCount(5);
    }

    public function test_infobip_send_failure_leaves_login_locked_without_trying_twilio(): void
    {
        $this->configureProvider();
        $this->configureInfobip();
        Http::fake([
            'https://example.api.infobip.com/2fa/2/pin?ncNeeded=false' =>
                Http::response(['pinId' => 'unsent-pin', 'smsStatus' => 'MESSAGE_NOT_SENT']),
        ]);
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);

        $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertServiceUnavailable();
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/login/sms-otp', ['code' => '123456'])->assertConflict();
        Http::assertSentCount(1);
    }

    public function test_a_pending_pin_cannot_be_checked_by_a_different_provider(): void
    {
        $this->configureInfobip();
        Http::fake([
            'https://example.api.infobip.com/2fa/2/pin?ncNeeded=false' =>
                Http::response(['pinId' => 'login-pin', 'smsStatus' => 'MESSAGE_SENT']),
        ]);
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);
        $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertAccepted();

        $this->configureProvider();
        $this->postJson('/login/sms-otp', ['code' => '123456'])->assertConflict();
        $this->getJson('/api/user')->assertUnauthorized();
        Http::assertSentCount(1);
    }

    public function test_expired_login_code_never_reaches_the_provider(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID], 201),
        ]);
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);
        $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertAccepted();

        $this->travel(6)->minutes();
        $this->postJson('/login/sms-otp', ['code' => '012345'])->assertConflict();
        Http::assertSentCount(1);
    }

    public function test_enrollment_send_limit_expires_and_allows_a_fresh_code(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID], 201),
        ]);
        $customer = User::factory()->create();
        $this->actingAs($customer)->withHeader('Origin', 'http://localhost:5173');
        $body = ['phone' => self::PHONE, 'current_password' => 'password'];

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/security/sms/start', $body)->assertAccepted();
        }
        $this->postJson('/api/security/sms/start', $body)->assertTooManyRequests();
        Http::assertSentCount(3);

        $this->travel(11)->minutes();
        $this->postJson('/api/security/sms/start', $body)->assertAccepted();
        Http::assertSentCount(4);
        $this->assertNull($customer->fresh()->sms_phone);
    }

    public function test_enrollment_limits_code_checks_and_keeps_the_phone_unverified(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID], 201),
            'https://verify.twilio.com/v2/Services/*/VerificationCheck' => Http::response(['status' => 'pending']),
        ]);
        $customer = User::factory()->create();
        $this->actingAs($customer)->withHeader('Origin', 'http://localhost:5173');
        $this->postJson('/api/security/sms/start', ['phone' => self::PHONE, 'current_password' => 'password'])->assertAccepted();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/security/sms/confirm', ['code' => '000000'])
                ->assertUnprocessable()->assertJsonValidationErrors('code');
        }
        $this->postJson('/api/security/sms/confirm', ['code' => '012345'])->assertTooManyRequests();
        Http::assertSentCount(6);
        $this->assertNull($customer->fresh()->sms_phone);
    }

    public function test_password_reset_invalidates_the_old_challenge_and_preserves_sms_sign_in(): void
    {
        $this->configureProvider();
        Http::fake([
            'https://verify.twilio.com/v2/Services/*/Verifications' => Http::response(['sid' => self::PROVIDER_SID], 201),
        ]);
        $customer = User::factory()->create(['sms_phone' => self::PHONE, 'sms_phone_verified_at' => now()]);
        $this->withHeader('Origin', 'http://localhost:5173')->withCredentials();
        $challenge = $this->postJson('/login', ['email' => $customer->email, 'password' => 'password'])->assertAccepted();
        $this->carrySession($challenge);

        $replacement = 'Synthetic-password-change!';
        $this->postJson('/reset-password', [
            'email' => $customer->email, 'password' => $replacement, 'password_confirmation' => $replacement,
            'token' => Password::broker()->createToken($customer),
        ])->assertOk();
        $this->postJson('/login/sms-otp', ['code' => '012345'])->assertConflict();
        $this->getJson('/api/user')->assertUnauthorized();
        Http::assertSentCount(1);

        $this->postJson('/login', ['email' => $customer->email, 'password' => $replacement])
            ->assertAccepted()->assertJsonPath('otp_required', true);
        $this->getJson('/api/user')->assertUnauthorized();
        Http::assertSentCount(2);
    }

    private function configureProvider(): void
    {
        config([
            'rasin.sms.provider' => 'twilio',
            'rasin.sms.account_sid' => 'AC'.str_repeat('0', 32),
            'rasin.sms.auth_token' => 'fixture-provider',
            'rasin.sms.verify_service_sid' => 'VA'.str_repeat('0', 32),
        ]);
        Http::preventStrayRequests();
    }

    private function configureInfobip(): void
    {
        config([
            'rasin.sms.provider' => 'infobip',
            'rasin.sms.infobip' => [
                'base_url' => 'example.api.infobip.com',
                'api_key' => 'fixture-provider',
                'application_id' => 'fixture-app',
                'message_id' => 'fixture-message',
                'sender' => 'InfoSMS',
            ],
        ]);
        Http::preventStrayRequests();
    }

    private function carrySession(TestResponse $response): string
    {
        // Laravel feature requests share guard and session instances.
        // Carry just the response cookie into a fresh request state.
        $name = config('session.cookie');
        $cookie = $response->getCookie($name);
        $this->assertNotNull($cookie);
        session()->flush();
        Auth::forgetGuards();
        $this->withCookie($name, $cookie->getValue());

        return $cookie->getValue();
    }
}
