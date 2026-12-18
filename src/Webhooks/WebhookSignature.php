<?php

declare(strict_types=1);

namespace Zumpo\Webhooks;

use JsonException;
use Zumpo\Exceptions\ZumpoSignatureException;

/**
 * Production HMAC-SHA256 webhook signature verification matching the Zumpo API contract.
 *
 * Wire contract:
 *  - Signature header: `x-zumpo-signature` (64-character lowercase hex digest, no prefix)
 *  - Timestamp header: `x-zumpo-timestamp` (strict integer Unix seconds)
 *  - Signed payload:   `<timestamp>.<rawBody>` using the verbatim UTF-8 webhook secret
 *  - Replay window:    bidirectional ±300 seconds by default
 */
final class WebhookSignature
{
    public const HEADER_SIGNATURE = 'x-zumpo-signature';
    public const HEADER_TIMESTAMP = 'x-zumpo-timestamp';
    public const HEADER_EVENT_ID = 'x-zumpo-event-id';
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    /**
     * Compute the lowercase 64-char hex HMAC-SHA256 signature for a webhook payload.
     */
    public static function compute(string $secret, int $timestampSeconds, string $rawBody): string
    {
        return hash_hmac('sha256', $timestampSeconds . '.' . $rawBody, $secret);
    }

    /**
     * Verify a webhook signature against a single signing secret and replay window.
     */
    public static function verify(
        string $rawBody,
        string $signature,
        string|int $timestamp,
        string $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowSeconds = null,
    ): bool {
        if ($secret === '') {
            return false;
        }

        return self::verifyAny(
            rawBody: $rawBody,
            signature: $signature,
            timestamp: $timestamp,
            secrets: [$secret],
            toleranceSeconds: $toleranceSeconds,
            nowSeconds: $nowSeconds,
        );
    }

    /**
     * Verify a webhook signature against one or more candidate secrets (for zero-downtime secret rotation).
     *
     * @param list<string> $secrets
     */
    public static function verifyAny(
        string $rawBody,
        string $signature,
        string|int $timestamp,
        array $secrets,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowSeconds = null,
    ): bool {
        if ($toleranceSeconds < 0 || $secrets === []) {
            return false;
        }

        $timestampSeconds = self::parseStrictTimestamp($timestamp);
        if ($timestampSeconds === null) {
            return false;
        }

        $now = $nowSeconds ?? time();
        if (abs($now - $timestampSeconds) > $toleranceSeconds) {
            return false;
        }

        if (!self::isValidSignatureFormat($signature)) {
            return false;
        }

        $matched = false;
        foreach ($secrets as $secret) {
            if (!is_string($secret) || $secret === '') {
                continue;
            }
            $expected = self::compute($secret, $timestampSeconds, $rawBody);
            if (hash_equals($expected, $signature)) {
                $matched = true;
            }
        }

        return $matched;
    }

    /**
     * Verify incoming webhook headers and raw body, then decode and return the event array.
     *
     * Pass the exact raw HTTP request body bytes (never re-serialized JSON).
     *
     * @param array<string, string|list<string>|null> $headers Case-insensitive HTTP headers
     * @param string|list<string>                     $secret  Single secret or list of secrets for rotation
     *
     * @return array<string, mixed>
     *
     * @throws ZumpoSignatureException
     */
    public static function constructEvent(
        string $rawBody,
        array $headers,
        string|array $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $nowSeconds = null,
    ): array {
        if ($toleranceSeconds < 0) {
            throw new ZumpoSignatureException('The webhook tolerance window must be non-negative.');
        }

        $signature = self::extractHeader($headers, self::HEADER_SIGNATURE);
        $rawTimestamp = self::extractHeader($headers, self::HEADER_TIMESTAMP);

        $timestampSeconds = self::parseStrictTimestamp($rawTimestamp);
        if ($timestampSeconds === null) {
            throw new ZumpoSignatureException('The webhook timestamp header is malformed.');
        }

        $now = $nowSeconds ?? time();
        if (abs($now - $timestampSeconds) > $toleranceSeconds) {
            throw new ZumpoSignatureException('The webhook timestamp is outside the tolerance window.');
        }

        $secrets = is_array($secret) ? array_values($secret) : [$secret];
        $matched = false;

        if (self::isValidSignatureFormat($signature)) {
            foreach ($secrets as $candidate) {
                if (!is_string($candidate) || $candidate === '') {
                    continue;
                }
                $expected = self::compute($candidate, $timestampSeconds, $rawBody);
                if (hash_equals($expected, $signature)) {
                    $matched = true;
                }
            }
        }

        if (!$matched) {
            throw new ZumpoSignatureException('The webhook signature does not match.');
        }

        // Decode JSON only after cryptographic signature verification succeeds.
        try {
            $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ZumpoSignatureException('The webhook body is not valid JSON.', 0, $e);
        }

        if (!is_array($decoded)) {
            throw new ZumpoSignatureException('The webhook body must decode to a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private static function isValidSignatureFormat(string $signature): bool
    {
        return preg_match('/\A[0-9a-f]{64}\z/', $signature) === 1;
    }

    private static function parseStrictTimestamp(string|int $timestamp): ?int
    {
        if (is_int($timestamp)) {
            return $timestamp >= 0 ? $timestamp : null;
        }

        if (preg_match('/\A\d+\z/', $timestamp) !== 1) {
            return null;
        }

        $parsed = (int) $timestamp;
        if ((string) $parsed !== $timestamp) {
            return null;
        }

        return $parsed;
    }

    /**
     * @param array<string, string|list<string>|null> $headers
     */
    private static function extractHeader(array $headers, string $name): string
    {
        $target = strtolower($name);
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $target) {
                continue;
            }
            $single = is_array($value) ? ($value[0] ?? null) : $value;
            if (is_string($single) && $single !== '') {
                return $single;
            }
        }

        throw new ZumpoSignatureException(sprintf('Missing %s header.', $name));
    }
}
