<?php

declare(strict_types=1);

namespace Zumpo\Exceptions;

use Throwable;
use Zumpo\Http\HttpResponse;

/**
 * Thrown when the Zumpo API returns a non-2xx HTTP response.
 */
final class ZumpoApiException extends ZumpoException
{
    public readonly int $status;
    public readonly string $type;
    public readonly string $errorCode;
    public readonly ?string $param;
    public readonly ?string $requestId;
    public readonly ?string $docUrl;
    /** @var array<string, mixed>|null */
    public readonly ?array $details;
    public readonly ?string $platform;
    /** @var array<string, mixed>|null */
    public readonly ?array $platformError;
    public ?int $retryAfterMs;

    /**
     * @param array<string, mixed>|null $details
     * @param array<string, mixed>|null $platformError
     */
    public function __construct(
        int $status,
        string $message,
        string $type = 'api_error',
        string $errorCode = 'unknown_error',
        ?string $param = null,
        ?string $requestId = null,
        ?string $docUrl = null,
        ?array $details = null,
        ?string $platform = null,
        ?array $platformError = null,
        ?int $retryAfterMs = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
        $this->status = $status;
        $this->type = $type;
        $this->errorCode = $errorCode;
        $this->param = $param;
        $this->requestId = $requestId;
        $this->docUrl = $docUrl;
        $this->details = $details;
        $this->platform = $platform;
        $this->platformError = $platformError;
        $this->retryAfterMs = $retryAfterMs;
    }

    /**
     * Build a typed API exception from an HTTP response, gracefully tolerating
     * non-JSON proxy error bodies or empty payloads.
     */
    public static function fromResponse(HttpResponse $response): self
    {
        $decoded = $response->json();
        $envelope = is_array($decoded) ? $decoded : [];

        return new self(
            status: $response->statusCode,
            message: self::nonEmptyString($envelope['error'] ?? null)
                ?? sprintf('Request failed with status %d', $response->statusCode),
            type: self::nonEmptyString($envelope['type'] ?? null) ?? 'api_error',
            errorCode: self::nonEmptyString($envelope['code'] ?? null) ?? 'unknown_error',
            param: self::nonEmptyString($envelope['param'] ?? null),
            requestId: self::nonEmptyString($envelope['requestId'] ?? null),
            docUrl: self::nonEmptyString($envelope['docUrl'] ?? null),
            details: self::assocArray($envelope['details'] ?? null),
            platform: self::nonEmptyString($envelope['platform'] ?? null),
            platformError: self::assocArray($envelope['platformError'] ?? null),
            retryAfterMs: $response->retryAfterMs(),
        );
    }

    /**
     * Whether this HTTP status represents a transient condition safe to retry.
     */
    public function isRetryable(): bool
    {
        return $this->status === 429 || $this->status >= 500;
    }

    private static function nonEmptyString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function assocArray(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        if ($value === []) {
            return [];
        }
        if (array_is_list($value)) {
            return null;
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
