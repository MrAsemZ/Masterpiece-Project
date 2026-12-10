<?php

namespace App\Services\Auth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class TwilioSmsVerification
{
    public function available(): bool
    {
        return preg_match('/\AAC[a-fA-F0-9]{32}\z/', (string) config('rasin.sms.account_sid')) === 1
            && preg_match('/\AVA[a-fA-F0-9]{32}\z/', (string) config('rasin.sms.verify_service_sid')) === 1
            && trim((string) config('rasin.sms.auth_token')) !== '';
    }

    public function send(string $phone): string
    {
        $response = $this->post('Verifications', ['To' => $phone, 'Channel' => 'sms']);
        $sid = $response->json('sid');

        abort_unless(
            $response->successful() && is_string($sid) && preg_match('/\AVE[a-fA-F0-9]{32}\z/', $sid),
            $response->tooManyRequests() ? 429 : 503,
            'Could not send a verification text. Try again later.',
        );

        return $sid;
    }

    public function approved(string $sid, string $code): bool
    {
        $response = $this->post('VerificationCheck', ['VerificationSid' => $sid, 'Code' => $code]);
        if ($response->notFound() || in_array((int) $response->json('code'), [60202, 60203], true)) {
            return false;
        }
        abort_unless(
            $response->successful(),
            $response->tooManyRequests() ? 429 : 503,
            'Could not check the verification code. Try again later.',
        );

        return $response->json('status') === 'approved';
    }

    private function post(string $endpoint, array $form): Response
    {
        abort_unless($this->available(), 503, 'SMS verification is not available. Try again later.');

        try {
            return Http::asForm()->acceptJson()
                ->withBasicAuth((string) config('rasin.sms.account_sid'), (string) config('rasin.sms.auth_token'))
                ->connectTimeout(3)->timeout(8)
                ->post('https://verify.twilio.com/v2/Services/'.config('rasin.sms.verify_service_sid').'/'.$endpoint, $form);
        } catch (ConnectionException) {
            abort(503, 'SMS verification is not available. Try again later.');
        }
    }
}
