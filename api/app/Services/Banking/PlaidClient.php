<?php

namespace App\Services\Banking;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class PlaidClient
{
    public function createLinkToken(int $userId, ?string $existing = null): array
    {
        $webhook = config('rasin.plaid.webhook_url');

        return $this->post('/link/token/create', [
            'client_name' => 'Rasin',
            'user' => ['client_user_id' => (string) $userId],
            'country_codes' => ['US'],
            'language' => 'en',
        ] + ($existing === null ? ['products' => ['transactions']] : ['access_token' => $existing])
            + ($webhook ? ['webhook' => $webhook] : []));
    }

    public function remove(string $token): void
    {
        $this->post('/item/remove', ['access_token' => $token]);
    }

    public function exchange(string $token): array
    {
        return $this->post('/item/public_token/exchange', ['public_token' => $token]);
    }

    public function sync(string $token, ?string $cursor): array
    {
        return $this->post('/transactions/sync', ['access_token' => $token, 'count' => 500]
            + ($cursor !== null ? ['cursor' => $cursor] : []));
    }

    public function verificationKey(string $id): array
    {
        $response = $this->post('/webhook_verification_key/get', ['key_id' => $id]);

        return is_array($response['key'] ?? null) ? $response['key'] : throw new PlaidFailure;
    }

    private function post(string $path, array $body): array
    {
        if (! config('rasin.plaid.client_id') || ! config('rasin.plaid.secret')) {
            throw new PlaidFailure;
        }

        try {
            $response = Http::asJson()->acceptJson()->connectTimeout(5)->timeout(15)
                ->post(config('rasin.plaid.base_url', 'https://sandbox.plaid.com').$path, [
                    'client_id' => config('rasin.plaid.client_id'),
                    'secret' => config('rasin.plaid.secret'),
                ] + $body);
        } catch (ConnectionException) {
            throw new PlaidFailure;
        }

        if (! $response->successful() || ! is_array($response->json())) {
            $code = $response->json('error_code');

            throw new PlaidFailure(is_string($code) ? $code : null);
        }

        return $response->json();
    }
}
