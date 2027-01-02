<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class VerifyAccountEmailRequest extends EmailVerificationRequest
{
    public function authorize(): bool
    {
        return $this->user() && ! $this->user()->is_admin
            && $this->hasValidSignature(false) && parent::authorize();
    }

    protected function failedAuthorization(): never
    {
        $page = match (true) {
            $this->user() === null => '/login?email_verification=signin',
            $this->user()->is_admin => '/admin',
            default => '/app/profile?email_verification=invalid#account-details',
        };

        throw new HttpResponseException(redirect()->away(rtrim(config('rasin.frontend_url'), '/').$page)
            ->header('Referrer-Policy', 'no-referrer'));
    }
}
