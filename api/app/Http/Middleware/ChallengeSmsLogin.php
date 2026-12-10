<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Auth\SmsChallenges;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Symfony\Component\HttpFoundation\Response;

class ChallengeSmsLogin
{
    public function __construct(
        private readonly SmsChallenges $challenges,
        private readonly LoginRateLimiter $limiter,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $request->session()->forget(SmsChallenges::LOGIN);
        $guard = Auth::guard(config('fortify.guard'));
        try {
            $matched = $guard->attemptWhen(
                $request->only(Fortify::username(), 'password'),
                fn (User $user) => $this->proceed($request, $user),
                $request->boolean('remember'),
            );
        } catch (HttpResponseException $challenged) {
            return $challenged->getResponse();
        }

        if ($matched) {
            return $next($request);
        }

        $this->limiter->increment($request);
        throw ValidationException::withMessages([Fortify::username() => [trans('auth.failed')]]);
    }

    private function proceed(Request $request, User $user): bool
    {
        abort_unless($user->status === 'active', 403);
        if (! $user->hasSmsOtp()) {
            return true;
        }

        $this->challenges->start($request, $user, $user->sms_phone, SmsChallenges::LOGIN);

        // End the password pipeline before SessionGuard can authenticate the user.
        // The next step requires the code from their verified phone.
        throw new HttpResponseException(response()->json([
            'otp_required' => true,
            'masked_phone' => SmsChallenges::mask($user->sms_phone),
        ], 202));
    }
}
