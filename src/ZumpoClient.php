<?php

declare(strict_types=1);

namespace Zumpo;

use InvalidArgumentException;
use JsonException;
use Zumpo\Exceptions\ZumpoApiException;
use Zumpo\Exceptions\ZumpoConnectionException;
use Zumpo\Http\CurlTransport;
use Zumpo\Http\HttpTransportInterface;
use Zumpo\Resources\Accounts;
use Zumpo\Resources\Ads;
use Zumpo\Resources\Events;
use Zumpo\Resources\Inbox;
use Zumpo\Resources\Media;
use Zumpo\Resources\Posts;
use Zumpo\Resources\Profiles;
use Zumpo\Resources\WebhookEndpoints;

/**
 * Official PHP 8.2+ client for the Zumpo API.
 */
final class ZumpoClient
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://api.zumpo.io';
    public const DEFAULT_MAX_RETRIES = 2;
    public const MAXIMUM_MAX_RETRIES = 10;
    public const DEFAULT_TIMEOUT_MS = 30_000;
    public const MINIMUM_TIMEOUT_MS = 1_000;
    public const MAXIMUM_TIMEOUT_MS = 600_000;
    public const BASE_BACKOFF_MS = 250;
    public const MAXIMUM_BACKOFF_MS = 20_000;
    public const IDEMPOTENCY_KEY_HEADER = 'Idempotency-Key';

    private readonly string $apiKey;
    private readonly string $baseUrl;
    private readonly int $timeoutMs;
    private readonly int $maxRetries;
    private readonly HttpTransportInterface $transport;
    /** @var callable(int): void */
    private readonly mixed $sleep;

    private ?Posts $posts = null;
    private ?Accounts $accounts = null;
    private ?Profiles $profiles = null;
    private ?Events $events = null;
    private ?Ads $ads = null;
    private ?Inbox $inbox = null;
    private ?Media $media = null;
    private ?WebhookEndpoints $webhooks = null;

    /**
     * @param callable(int): void|null $sleep Optional sleep hook receiving delay in milliseconds (useful for tests).
     */
    public function __construct(
        string $apiKey,
        string $baseUrl = self::DEFAULT_BASE_URL,
        int $timeoutMs = self::DEFAULT_TIMEOUT_MS,
        int $maxRetries = self::DEFAULT_MAX_RETRIES,
        ?HttpTransportInterface $transport = null,
        ?callable $sleep = null,
    ) {
        $trimmedKey = trim($apiKey);
        if ($trimmedKey === '') {
            throw new InvalidArgumentException('A non-empty Zumpo API key is required.');
        }

        $trimmedBaseUrl = rtrim(trim($baseUrl), '/');
        if ($trimmedBaseUrl === '') {
            throw new InvalidArgumentException('baseUrl must be a non-empty URL.');
        }

        if ($maxRetries < 0 || $maxRetries > self::MAXIMUM_MAX_RETRIES) {
            throw new InvalidArgumentException(
                sprintf('maxRetries must be an integer between 0 and %d.', self::MAXIMUM_MAX_RETRIES),
            );
        }

        if ($timeoutMs < self::MINIMUM_TIMEOUT_MS || $timeoutMs > self::MAXIMUM_TIMEOUT_MS) {
            throw new InvalidArgumentException(
                sprintf(
                    'timeoutMs must be an integer between %d and %d.',
                    self::MINIMUM_TIMEOUT_MS,
                    self::MAXIMUM_TIMEOUT_MS,
                ),
            );
        }

        $this->apiKey = $trimmedKey;
        $this->baseUrl = $trimmedBaseUrl;
        $this->timeoutMs = $timeoutMs;
        $this->maxRetries = $maxRetries;
        $this->transport = $transport ?? new CurlTransport();
        $this->sleep = $sleep ?? static function (int $ms): void {
            if ($ms > 0) {
                usleep($ms * 1000);
            }
        };
    }

    public function posts(): Posts
    {
        return $this->posts ??= new Posts($this);
    }

    public function accounts(): Accounts
    {
        return $this->accounts ??= new Accounts($this);
    }

    public function profiles(): Profiles
    {
        return $this->profiles ??= new Profiles($this);
    }

    public function events(): Events
    {
        return $this->events ??= new Events($this);
    }

    public function ads(): Ads
    {
        return $this->ads ??= new Ads($this);
    }

    public function inbox(): Inbox
    {
        return $this->inbox ??= new Inbox($this);
    }

    public function media(): Media
    {
        return $this->media ??= new Media($this);
    }

    public function webhooks(): WebhookEndpoints
    {
        return $this->webhooks ??= new WebhookEndpoints($this);
    }

    /**
     * Send an authenticated request to any Zumpo API endpoint with automatic retries,
     * Retry-After backoff, and stable Idempotency-Key generation for mutating requests.
     *
     * Supported $options keys:
     *  - `query`: array<string, string|int|float|bool|null>
     *  - `body`: array<mixed>|object|null
     *  - `headers`: array<string, string>
     *  - `idempotencyKey`: string|null
     *  - `timeoutMs`: int|null
     *
     * @param array{
     *     query?: array<string, string|int|float|bool|null>,
     *     body?: array<mixed>|object|null,
     *     headers?: array<string, string>,
     *     idempotencyKey?: string|null,
     *     timeoutMs?: int|null,
     * } $options
     *
     * @throws ZumpoApiException
     * @throws ZumpoConnectionException
     */
    public function request(string $method, string $path, array $options = []): mixed
    {
        $upperMethod = strtoupper(trim($method));
        if ($upperMethod === '') {
            throw new InvalidArgumentException('HTTP method must be a non-empty string.');
        }

        $query = $options['query'] ?? [];
        $url = $this->buildUrl($path, $query);

        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
            'User-Agent' => sprintf('zumpo-php/%s php/%s', self::VERSION, PHP_VERSION),
        ];

        $requestBody = null;
        if (array_key_exists('body', $options) && $options['body'] !== null) {
            try {
                // Serialize once outside the retry loop so every attempt sends identical bytes.
                $requestBody = json_encode($options['body'], JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                throw new InvalidArgumentException('Failed to JSON-encode request body: ' . $e->getMessage(), 0, $e);
            }
            $headers['Content-Type'] = 'application/json';
        }

        if (isset($options['headers']) && is_array($options['headers'])) {
            foreach ($options['headers'] as $name => $value) {
                $headers[(string) $name] = (string) $value;
            }
        }

        // Generate Idempotency-Key ONCE outside the retry loop for non-idempotent/mutating methods.
        if (!in_array($upperMethod, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $providedKey = $options['idempotencyKey'] ?? null;
            if (!$this->hasHeader($headers, self::IDEMPOTENCY_KEY_HEADER)) {
                $headers[self::IDEMPOTENCY_KEY_HEADER] =
                    is_string($providedKey) && trim($providedKey) !== ''
                        ? trim($providedKey)
                        : self::generateUuidV4();
            }
        }

        $attemptTimeoutMs = $options['timeoutMs'] ?? $this->timeoutMs;
        if ($attemptTimeoutMs < self::MINIMUM_TIMEOUT_MS || $attemptTimeoutMs > self::MAXIMUM_TIMEOUT_MS) {
            throw new InvalidArgumentException(
                sprintf(
                    'timeoutMs must be an integer between %d and %d.',
                    self::MINIMUM_TIMEOUT_MS,
                    self::MAXIMUM_TIMEOUT_MS,
                ),
            );
        }

        $lastError = null;
        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            if ($attempt > 0) {
                ($this->sleep)($this->computeBackoffMs($attempt, $lastError));
            }

            try {
                $response = $this->transport->send(
                    method: $upperMethod,
                    url: $url,
                    headers: $headers,
                    body: $requestBody,
                    timeoutMs: $attemptTimeoutMs,
                );
            } catch (ZumpoConnectionException $e) {
                $lastError = $e;
                continue;
            }

            if ($response->isSuccessful()) {
                return $response->json();
            }

            $apiError = ZumpoApiException::fromResponse($response);
            if (!$apiError->isRetryable()) {
                throw $apiError;
            }

            $lastError = $apiError;
        }

        throw $lastError ?? new ZumpoConnectionException('Request failed.');
    }

    /**
     * Generate a random RFC 4122 version 4 UUID for Idempotency-Key or eventId values.
     */
    public static function generateUuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * @param array<string, string|int|float|bool|null> $query
     */
    private function buildUrl(string $path, array $query): string
    {
        $normalizedPath = '/' . ltrim($path, '/');

        // Canonical OpenAPI paths already include `/v1/...`; avoid doubling `/v1/v1/...`
        // if the caller configured baseUrl as `https://api.zumpo.io/v1`.
        $base = $this->baseUrl;
        if (str_ends_with($base, '/v1') && ($normalizedPath === '/v1' || str_starts_with($normalizedPath, '/v1/'))) {
            $base = substr($base, 0, -3);
        }

        $filteredQuery = [];
        foreach ($query as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_bool($value)) {
                $filteredQuery[$key] = $value ? 'true' : 'false';
            } else {
                $filteredQuery[$key] = (string) $value;
            }
        }

        $url = $base . $normalizedPath;
        if ($filteredQuery !== []) {
            $url .= '?' . http_build_query($filteredQuery, '', '&', PHP_QUERY_RFC3986);
        }

        return $url;
    }

    private function computeBackoffMs(int $attempt, ZumpoApiException|ZumpoConnectionException|null $previous): int
    {
        if ($previous instanceof ZumpoApiException && $previous->retryAfterMs !== null) {
            return min(max(0, $previous->retryAfterMs), self::MAXIMUM_BACKOFF_MS);
        }

        $exponential = self::BASE_BACKOFF_MS * (2 ** ($attempt - 1));
        $jitterMax = (int) floor($exponential * 0.25);
        $jitter = $jitterMax > 0 ? random_int(0, $jitterMax) : 0;

        return min((int) $exponential + $jitter, self::MAXIMUM_BACKOFF_MS);
    }

    /**
     * @param array<string, string> $headers
     */
    private function hasHeader(array $headers, string $target): bool
    {
        $needle = strtolower($target);
        foreach ($headers as $name => $_) {
            if (strtolower($name) === $needle) {
                return true;
            }
        }

        return false;
    }
}
