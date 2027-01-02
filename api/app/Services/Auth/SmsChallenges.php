<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;

class SmsChallenges
{
    private const LIFETIME = 300;

    public const LOGIN = 'sms.login';

    public const ENROLL = 'sms.enrollment';

    public function __construct(
        private readonly TwilioSmsVerification $twilio,
        private readonly InfobipSmsVerification $infobip,
    ) {}

    public function available(): bool
    {
        return $this->provider(config('rasin.sms.provider'))?->available() ?? false;
    }

    public function start(Request $request, User $user, string $phone, string $purpose): void
    {
        $request->session()->forget($purpose);
        $this->throttle('send:user:'.$user->id, 3, 600);
        $this->throttle('send:phone:'.hash_hmac('sha256', $phone, (string) config('app.key')), 3, 600);
        $this->throttle('send:ip:'.$request->ip(), 15, 600);

        $providerName = config('rasin.sms.provider');
        $provider = $this->provider($providerName);
        abort_if($provider === null, 503, 'SMS verification is not available. Try again later.');
        $sid = $provider->send($phone);

        if ($purpose === self::LOGIN) {
            $request->session()->regenerate(true);
        }
        $request->session()->put($purpose, [
            'user' => $user->id,
            'password_state' => hash('sha256', $user->getAuthPassword()),
            'phone' => Crypt::encryptString($phone),
            'sid' => $sid,
            'provider' => $providerName,
            'remember' => $request->boolean('remember'),
            'expires' => now()->timestamp + self::LIFETIME,
        ]);
    }

    public function pending(Request $request, string $purpose): array
    {
        $challenge = $request->session()->get($purpose);
        if ($challenge === null || $challenge['expires'] <= now()->timestamp) {
            $request->session()->forget($purpose);
            abort(409, 'This verification expired. Start again.');
        }

        return $challenge;
    }

    public function phone(array $challenge): string
    {
        return Crypt::decryptString($challenge['phone']);
    }

    public function validFor(array $challenge, User $user): bool
    {
        return $challenge['user'] === $user->id
            && $user->status === 'active'
            && ! $user->is_admin
            && hash_equals($challenge['password_state'], hash('sha256', $user->getAuthPassword()));
    }

    public function verify(Request $request, array $challenge, string $purpose, string $code): void
    {
        $providerName = $challenge['provider'] ?? 'twilio';
        $provider = $this->provider($providerName);
        if ($provider === null || $providerName !== config('rasin.sms.provider')) {
            $request->session()->forget($purpose);
            abort(409, 'Start a new verification.');
        }

        $id = hash('sha256', $challenge['sid']);
        $used = 'rasin:sms:used:'.$id;
        abort_if(Cache::has($used), 409, 'This verification was already used. Start again.');
        $this->throttle('check:user:'.$challenge['user'], 10, self::LIFETIME);
        $this->throttle('check:sid:'.$id, 5, self::LIFETIME);
        $this->throttle('check:ip:'.$request->ip(), 30, self::LIFETIME);

        if (! $provider->approved($challenge['sid'], $code)) {
            $message = 'The verification code was not accepted.';
            throw new HttpResponseException(response()->json([
                'message' => $message,
                'errors' => ['code' => [$message]],
            ], 422));
        }

        abort_unless(Cache::add($used, true, 600), 409, 'This verification was already used. Start again.');
        $request->session()->forget($purpose);
    }

    public static function mask(string $phone): string
    {
        return '•••• '.substr($phone, -4);
    }

    private function provider(?string $name): TwilioSmsVerification|InfobipSmsVerification|null
    {
        return match ($name) {
            'twilio' => $this->twilio,
            'infobip' => $this->infobip,
            default => null,
        };
    }

    private function throttle(string $key, int $limit, int $seconds): void
    {
        abort_if(RateLimiter::hit('rasin:sms:'.$key, $seconds) > $limit, 429, 'Too many verification attempts. Try again later.');
    }
}
