<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AccountEmailDelivery
{
    public function available(): bool
    {
        $transport = config('mail.mailers.'.config('mail.default').'.transport');

        return $transport === 'smtp' || ($transport === 'array' && app()->runningUnitTests());
    }

    public function send(User $user): bool
    {
        if ($user->is_admin || $user->hasVerifiedEmail() || ! $this->available()) {
            return false;
        }

        try {
            $user->notify(new VerifyEmail);
        } catch (TransportExceptionInterface) {
            Log::warning('Account verification email delivery failed.');

            return false;
        }

        return true;
    }
}
