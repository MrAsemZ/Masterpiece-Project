<?php

namespace App\Services\Gemini;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiClient
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/';

    private bool $transient = false;

    public function transientFailure(): bool
    {
        return $this->transient;
    }

    public function configured(): bool
    {
        $key = config('rasin.gemini.api_key');

        return is_string($key) && preg_match('/\A[\x21-\x7e]+\z/', $key)
            && preg_match('/\Agemini-[a-z0-9][a-z0-9.-]{0,79}\z/', $this->model())
            && (! app()->runningUnitTests() || Http::preventingStrayRequests());
    }

    public function model(): string
    {
        return (string) config('rasin.gemini.model');
    }

    // Reject obvious identifiers and credentials at the provider boundary.
    // Free text can still identify a customer, so demos must use synthetic data.
    public function sensitive(string $text): bool
    {
        $key = config('rasin.gemini.api_key');

        return (filled($key) && str_contains($text, $key))
            || preg_match('/@|https?:\/\/|(?:\d[ .()-]*){9,}|[a-z0-9_-]{32,}|\b(?:password|api[ _-]?key|secret|token|bearer|ssn)\b/i', $text);
    }

    public function generate(string $instructions, string $input, ?array $schema = null): ?string
    {
        $this->transient = false;
        if (! $this->configured() || $this->sensitive($input)) {
            return null;
        }

        $generation = ['maxOutputTokens' => 1024];
        if ($schema !== null) {
            $generation += ['responseMimeType' => 'application/json', 'responseJsonSchema' => $schema];
        }

        try {
            $response = Http::acceptJson()->withoutRedirecting()->connectTimeout(2)->timeout(10)
                ->withHeaders(['x-goog-api-key' => config('rasin.gemini.api_key')])
                ->post(self::ENDPOINT.$this->model().':generateContent', [
                    'systemInstruction' => ['parts' => [['text' => $instructions]]],
                    'contents' => [['role' => 'user', 'parts' => [['text' => $input]]]],
                    'generationConfig' => $generation,
                ]);
        } catch (ConnectionException) {
            $this->transient = true;
            return null;
        }

        $this->transient = $response->serverError() || in_array($response->status(), [408, 429], true);
        if (! $response->ok() || $response->json('candidates.0.finishReason') !== 'STOP') {
            return null;
        }

        $parts = $response->json('candidates.0.content.parts');
        if (! is_array($parts) || count($parts) !== 1 || ($parts[0]['thought'] ?? false)) {
            return null;
        }

        $text = $parts[0]['text'] ?? null;
        if (! is_string($text) || trim($text) === '' || $this->sensitive($text)) {
            return null;
        }

        return trim($text);
    }
}
