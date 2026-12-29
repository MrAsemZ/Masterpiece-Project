<?php

namespace Tests\Feature;

use Mockery;
use Stripe\ApiRequestor;
use Stripe\Exception\ApiConnectionException;
use Stripe\HttpClient\ClientInterface;

trait FakesStripe
{
    private array $replies = [];
    private array $calls = [];

    protected function setUpFakesStripe(): void
    {
        config([
            'rasin.stripe.secret_key' => 'sk_test_'.bin2hex(random_bytes(12)),
            'rasin.stripe.prices.legacy' => 'price_test_monthly',
            'rasin.stripe.prices.monthly' => 'price_test_monthly_v2',
            'rasin.stripe.prices.yearly' => 'price_test_yearly',
            'rasin.stripe.webhook_secret' => 'whsec_'.bin2hex(random_bytes(12)),
            'rasin.stripe.frontend_url' => 'http://localhost:5173',
        ]);
        $previous = ApiRequestor::httpClient();
        $client = Mockery::mock(ClientInterface::class);
        $client->shouldReceive('request')->andReturnUsing(function ($method, $url, $headers, $params) {
            $path = strtoupper($method).' '.parse_url($url, PHP_URL_PATH);
            $key = null;
            foreach ($headers as $header) {
                if (str_starts_with(strtolower($header), 'idempotency-key:')) {
                    $key = trim(explode(':', $header, 2)[1]);
                }
            }
            $this->calls[] = compact('path', 'params', 'key');
            $this->assertNotEmpty($this->replies, "Unexpected Stripe request to $path");
            [$expected, $body, $status] = array_shift($this->replies);
            $this->assertSame($expected, $path);
            if ($body instanceof ApiConnectionException) {
                throw $body;
            }

            return [json_encode($body, JSON_THROW_ON_ERROR), $status, []];
        });
        ApiRequestor::setHttpClient($client);
        $this->beforeApplicationDestroyed(function () use ($previous) {
            ApiRequestor::setHttpClient($previous);
            $this->assertEmpty($this->replies, 'Some expected Stripe requests were never made.');
        });
    }

    private function reply(string $path, array|ApiConnectionException $body, int $status = 200): void
    {
        $this->replies[] = [$path, $body, $status];
    }
}
