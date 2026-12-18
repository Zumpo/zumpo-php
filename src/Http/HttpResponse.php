<?php

declare(strict_types=1);

namespace Zumpo\Http;

use JsonException;

/**
 * Immutable HTTP response returned by an HttpTransportInterface implementation.
 */
final readonly class HttpResponse
{
    /** @var array<string, string|list<string>> */
    public array $headers;

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        public int $statusCode,
        array $headers = [],
        public string $body = '',
    ) {
        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = $value;
        }
        $this->headers = $normalized;
    }

    public function isSuccessful(): bool
    {
        return $this->statusCode >= 200 && $this->statusCode < 300;
    }

    /**
     * Case-insensitive header lookup returning the first non-empty string value.
     */
    public function header(string $name): ?string
    {
        $key = strtolower($name);
        if (!array_key_exists($key, $this->headers)) {
            return null;
        }

        $value = $this->headers[$key];
        if (is_array($value)) {
            foreach ($value as $item) {
                if ($item !== '') {
                    return $item;
                }
            }

            return null;
        }

        return $value !== '' ? $value : null;
    }

    /**
     * Parse the Retry-After header (numeric seconds or HTTP-date) into milliseconds.
     */
    public function retryAfterMs(?int $nowSeconds = null): ?int
    {
        $raw = $this->header('retry-after');
        if ($raw === null) {
            return null;
        }

        $trimmed = trim($raw);
        if ($trimmed === '') {
            return null;
        }

        if (is_numeric($trimmed)) {
            $seconds = (float) $trimmed;
            if (is_finite($seconds) && $seconds >= 0.0) {
                return (int) round($seconds * 1000.0);
            }

            return null;
        }

        $parsed = strtotime($trimmed);
        if ($parsed === false) {
            return null;
        }

        $now = $nowSeconds ?? time();

        return max(0, ($parsed - $now) * 1000);
    }

    /**
     * Decode the response body as JSON, returning null for empty bodies and a
     * bounded text envelope when a proxy returns non-JSON (such as HTML 502).
     */
    public function json(): mixed
    {
        if ($this->body === '') {
            return null;
        }

        try {
            return json_decode($this->body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return ['error' => substr($this->body, 0, 500)];
        }
    }
}
