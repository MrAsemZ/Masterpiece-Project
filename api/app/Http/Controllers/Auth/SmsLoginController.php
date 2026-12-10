<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VerifySmsCodeRequest;
use App\Models\User;
use App\Services\Auth\SmsChallenges;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SmsLoginController extends Controller
{
    public function __invoke(VerifySmsCodeRequest $request, SmsChallenges $challenges): Response
    {
        $challenge = $challenges->pending($request, SmsChallenges::LOGIN);
        $user = User::query()->find($challenge['user']);
        abort_unless($this->valid($challenges, $challenge, $user), 409, 'Start a new sign-in.');
        $challenges->verify($request, $challenge, SmsChallenges::LOGIN, $request->validated('code'));

        $user->refresh();
        abort_unless($this->valid($challenges, $challenge, $user), 409, 'Start a new sign-in.');
        Auth::guard(config('fortify.guard'))->login($user, $challenge['remember']);
        $request->session()->regenerate(true);

        return response()->noContent();
    }

    private function valid(SmsChallenges $challenges, array $challenge, ?User $user): bool
    {
        return $user !== null && $user->hasSmsOtp() && $challenges->validFor($challenge, $user)
            && hash_equals($user->sms_phone, $challenges->phone($challenge));
    }
}
