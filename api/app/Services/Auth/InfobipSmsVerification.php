<?php

namespace App\Services\Auth;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class InfobipSmsVerification
{
    public function available(): bool
    {
        return $this->baseUrl() !== null
            && trim((string) config('rasin.sms.infobip.api_key')) !== ''
            && trim((string) config('rasin.sms.infobip.application_id')) !== ''
            && trim((string) config('rasin.sms.infobip.message_id')) !== '';
    }

    public function send(string $phone): string
    {
        $response = $this->post('/pin?ncNeeded=false', [
            'applicationId' => (string) config('rasin.sms.infobip.application_id'),
            'messageId' => (string) config('rasin.sms.infobip.message_id'),
            'to' => ltrim($phone, '+'),
            ...array_filter(['from' => config('rasin.sms.infobip.sender')]),
        ]);
        $id = $response->json('pinId');

        abort_unless(
            $response->successful() && $response->json('smsStatus') === 'MESSAGE_SENT' && $this->validPinId($id),
            $response->tooManyRequests() ? 429 : 503,
            'Could not send a verification text. Try again later.',
        );

        return $id;
    }

    public function approved(string $id, string $code): bool
    {
        if (! $this->validPinId($id)) {
            return false;
        }

        $response = $this->post('/pin/'.$id.'/verify', ['pin' => $code]);
        if ($response->notFound()) {
            return false;
        }
        abort_unless(
            $response->successful(),
            $response->tooManyRequests() ? 429 : 503,
            'Could not check the verification code. Try again later.',
        );

        return $response->json('verified') === true;
    }

    private function post(string $path, array $body): Response
    {
        abort_unless($this->available(), 503, 'SMS verification is not available. Try again later.');

        try {
            return Http::acceptJson()->withToken((string) config('rasin.sms.infobip.api_key'), 'App')
                ->withoutRedirecting()->connectTimeout(3)->timeout(8)
                ->post($this->baseUrl().'/2fa/2'.$path, $body);
        } catch (ConnectionException) {
            abort(503, 'SMS verification is not available. Try again later.');
        }
    }

    private function baseUrl(): ?string
    {
        $value = rtrim(trim((string) config('rasin.sms.infobip.base_url')), '/');
        $url = Str::contains($value, '://') ? $value : 'https://'.$value;

        return preg_match('~\Ahttps://[a-z0-9][a-z0-9-]*\.api(?:-[a-z0-9-]+)?\.infobip\.com\z~i', $url) === 1
            ? $url : null;
    }

    private function validPinId(mixed $id): bool
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{1,128}\z/', $id) === 1;
    }
}
