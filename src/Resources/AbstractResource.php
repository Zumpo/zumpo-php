<?php

declare(strict_types=1);

namespace Zumpo\Resources;

use InvalidArgumentException;
use Zumpo\ZumpoClient;

/**
 * Shared helper base for typed API resource classes.
 */
abstract class AbstractResource
{
    public function __construct(
        protected readonly ZumpoClient $client,
    ) {
    }

    /**
     * Percent-encode a single path parameter segment so untrusted IDs cannot traverse paths.
     */
    protected function encodeSegment(string $value, string $paramName): string
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            throw new InvalidArgumentException(sprintf("Path parameter '%s' must be a non-empty string.", $paramName));
        }

        return rawurlencode($trimmed);
    }

    /**
     * @param array<string, string|int|float|bool|null> $query
     * @param array<mixed>|null                         $body
     *
     * @return array<string, mixed>
     */
    protected function requestArray(
        string $method,
        string $path,
        array $query = [],
        ?array $body = null,
        ?string $idempotencyKey = null,
    ): array {
        $options = [];
        if ($query !== []) {
            $options['query'] = $query;
        }
        if ($body !== null) {
            $options['body'] = $body;
        }
        if ($idempotencyKey !== null) {
            $options['idempotencyKey'] = $idempotencyKey;
        }

        $result = $this->client->request($method, $path, $options);

        return is_array($result) ? $result : [];
    }

    /**
     * @param array<string, string|int|float|bool|null> $query
     */
    protected function requestMixed(
        string $method,
        string $path,
        array $query = [],
        ?string $idempotencyKey = null,
    ): mixed {
        $options = [];
        if ($query !== []) {
            $options['query'] = $query;
        }
        if ($idempotencyKey !== null) {
            $options['idempotencyKey'] = $idempotencyKey;
        }

        return $this->client->request($method, $path, $options);
    }
}
