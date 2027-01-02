<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyAccountEmailRequest;
use App\Services\Auth\AccountEmailDelivery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountEmailVerificationController extends Controller
{
    public function verify(VerifyAccountEmailRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->away(rtrim(config('rasin.frontend_url'), '/').'/app/profile?email_verification=complete#account-details')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function send(Request $request, AccountEmailDelivery $delivery): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['verified' => true]);
        }

        abort_unless($delivery->send($user), 503, 'Verification email is unavailable right now.');

        return response()->json(['verified' => false], 202);
    }
}
