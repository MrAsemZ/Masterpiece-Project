<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StartSmsEnrollmentRequest;
use App\Http\Requests\Api\VerifySmsCodeRequest;
use App\Models\User;
use App\Services\Auth\SmsChallenges;
use App\Services\Auth\TwilioSmsVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SmsSecurityController extends Controller
{
    public function __construct(
        private readonly SmsChallenges $challenges,
        private readonly TwilioSmsVerification $provider,
    ) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json($this->status($request->user()));
    }

    public function start(StartSmsEnrollmentRequest $request): JsonResponse
    {
        $user = $request->user();
        abort_if($user->hasSmsOtp(), 409, 'SMS verification is already set up.');

        $this->challenges->start($request, $user, $request->validated('phone'), SmsChallenges::ENROLL);

        return response()->json(['verification_required' => true], 202);
    }

    public function confirm(VerifySmsCodeRequest $request): JsonResponse
    {
        $user = $request->user();
        $challenge = $this->challenges->pending($request, SmsChallenges::ENROLL);
        abort_unless($this->challenges->validFor($challenge, $user) && ! $user->hasSmsOtp(), 409, 'Start a new verification.');
        $this->challenges->verify($request, $challenge, SmsChallenges::ENROLL, $request->validated('code'));

        $user = DB::transaction(function () use ($user, $challenge): User {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($this->challenges->validFor($challenge, $current) && ! $current->hasSmsOtp(), 409, 'Start a new verification.');
            $current->forceFill([
                'sms_phone' => $this->challenges->phone($challenge),
                'sms_phone_verified_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();

            return $current;
        });

        return response()->json($this->status($user));
    }

    private function status(User $user): array
    {
        return [
            'available' => $this->provider->available(),
            'enrolled' => $user->hasSmsOtp(),
            'masked_phone' => $user->hasSmsOtp() ? SmsChallenges::mask($user->sms_phone) : null,
        ];
    }
}
