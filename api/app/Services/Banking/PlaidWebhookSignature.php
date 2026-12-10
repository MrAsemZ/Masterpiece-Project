<?php

namespace App\Services\Banking;

use Illuminate\Support\Facades\Cache;

class PlaidWebhookSignature
{
    public function __construct(private PlaidClient $client) {}

    public function valid(string $jwt, string $body): bool
    {
        $parts = explode('.', $jwt);
        if (count($parts) !== 3 || strlen($jwt) > 4096) {
            return false;
        }
        [$header, $claims, $compactSignature] = $parts;
        $metadata = json_decode($this->decode($header) ?? '', true);
        $payload = json_decode($this->decode($claims) ?? '', true);
        $signature = $this->decode($compactSignature);
        $keyId = $metadata['kid'] ?? null;
        $issuedAt = $payload['iat'] ?? null;
        $digest = $payload['request_body_sha256'] ?? null;
        $now = now()->timestamp;

        if (($metadata['alg'] ?? null) !== 'ES256' || ! is_string($keyId) || ! preg_match('/^[a-zA-Z0-9_-]{1,128}$/D', $keyId)
            || ! is_int($issuedAt) || $issuedAt < $now - 300 || $issuedAt > $now + 30
            || ! is_string($digest) || ! hash_equals(hash('sha256', $body), $digest)
            || $signature === null || strlen($signature) !== 64) {
            return false;
        }

        $key = Cache::remember('plaid:sandbox:verification-key:'.$keyId, 600, fn () => $this->client->verificationKey($keyId));
        if (($key['kid'] ?? null) !== $keyId || ($key['alg'] ?? null) !== 'ES256'
            || ($key['kty'] ?? null) !== 'EC' || ($key['crv'] ?? null) !== 'P-256'
            || (isset($key['expired_at']) && $key['expired_at'] <= $now)) {
            return false;
        }

        $x = $this->decode(is_string($key['x'] ?? null) ? $key['x'] : '');
        $y = $this->decode(is_string($key['y'] ?? null) ? $key['y'] : '');
        if (strlen($x ?? '') !== 32 || strlen($y ?? '') !== 32) {
            return false;
        }

        // OpenSSL expects a DER P-256 public key and a DER ECDSA signature.
        // Plaid supplies point coordinates and a fixed-width signature instead.
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d03010703420004').$x.$y;
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $publicKey = openssl_pkey_get_public($pem);
        $integers = $this->integer(substr($signature, 0, 32)).$this->integer(substr($signature, 32));

        return $publicKey !== false
            && openssl_verify("$header.$claims", "\x30".chr(strlen($integers)).$integers, $publicKey, OPENSSL_ALGO_SHA256) === 1;
    }

    private function decode(string $text): ?string
    {
        if (! preg_match('/^[A-Za-z0-9_-]+$/D', $text)) {
            return null;
        }

        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }

    private function integer(string $bytes): string
    {
        $value = ltrim($bytes, "\0") ?: "\0";
        if (ord($value[0]) & 0x80) {
            $value = "\0".$value;
        }

        return "\x02".chr(strlen($value)).$value;
    }
}
