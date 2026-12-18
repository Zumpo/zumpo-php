<?php

declare(strict_types=1);

namespace Zumpo\Resources;

use InvalidArgumentException;
use Zumpo\ZumpoClient;

/**
 * Server-side Conversions API (CAPI) and event ingestion endpoints (`/v1/events`).
 */
final class Events extends AbstractResource
{
    private const SHA256_HEX_PATTERN = '/\A[0-9a-f]{64}\z/i';
    private const MAX_UNIX_SECONDS = 100_000_000_000;

    /**
     * Send a batch of conversion events (`POST /v1/events`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function send(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/events', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Ergonomic helper for sending a single server-side CAPI event (e.g. WooCommerce or Laravel Purchase)
     * via `POST /v1/events`.
     *
     * Pass raw `email` and `phone` inside `$event['user']` — Zumpo normalizes and hashes
     * identifiers per ad platform automatically.
     *
     * @param array<string, mixed> $event   Event fields (`eventId`, `orderId`, `eventTime`, `value`, `currency`, `user`, `items`, `sourceUrl`, `actionSource`, `consent`, `campaign`, `platformData`)
     * @param array<string, mixed> $options Optional batch-level options (`destinations`, `idempotencyKey`)
     *
     * @return array{eventId: string, response: array<string, mixed>}
     */
    public function track(string $profileId, string $eventName, array $event = [], array $options = []): array
    {
        $trimmedProfileId = trim($profileId);
        if ($trimmedProfileId === '') {
            throw new InvalidArgumentException('profileId must be a non-empty string.');
        }

        $trimmedEventName = trim($eventName);
        if ($trimmedEventName === '') {
            throw new InvalidArgumentException('eventName must be a non-empty string.');
        }

        $eventTime = $event['eventTime'] ?? time();
        if (!is_int($eventTime) || $eventTime < 0 || $eventTime > self::MAX_UNIX_SECONDS) {
            throw new InvalidArgumentException(
                'eventTime must be a Unix timestamp in seconds (not milliseconds).',
            );
        }

        $user = is_array($event['user'] ?? null) ? $event['user'] : [];
        if (isset($user['email']) && is_string($user['email']) && preg_match(self::SHA256_HEX_PATTERN, trim($user['email'])) === 1) {
            throw new InvalidArgumentException(
                'user.email looks like a SHA-256 hex digest. Pass the raw email; Zumpo normalizes and hashes identifiers per platform.',
            );
        }
        if (isset($user['phone']) && is_string($user['phone']) && preg_match(self::SHA256_HEX_PATTERN, trim($user['phone'])) === 1) {
            throw new InvalidArgumentException(
                'user.phone looks like a SHA-256 hex digest. Pass the raw phone number; Zumpo normalizes and hashes identifiers per platform.',
            );
        }

        if (!isset($user['ipAddress']) && isset($user['ip']) && is_string($user['ip'])) {
            $user['ipAddress'] = $user['ip'];
            unset($user['ip']);
        }

        $eventId = null;
        if (isset($event['eventId']) && is_string($event['eventId']) && trim($event['eventId']) !== '') {
            $eventId = trim($event['eventId']);
        } elseif (isset($event['orderId']) && is_string($event['orderId']) && trim($event['orderId']) !== '') {
            $eventId = trim($event['orderId']);
        } else {
            $eventId = ZumpoClient::generateUuidV4();
        }

        $eventPayload = [
            'eventName' => $trimmedEventName,
            'eventId' => $eventId,
            'eventTime' => $eventTime,
            'user' => $user === [] ? new \stdClass() : $user,
        ];

        foreach (['value', 'currency', 'items', 'sourceUrl', 'campaign', 'actionSource', 'consent', 'messaging', 'platformData'] as $field) {
            if (array_key_exists($field, $event) && $event[$field] !== null) {
                $eventPayload[$field] = $event[$field];
            }
        }

        $body = [
            'profileId' => $trimmedProfileId,
            'events' => [$eventPayload],
        ];
        if (isset($options['destinations']) && is_array($options['destinations'])) {
            $body['destinations'] = $options['destinations'];
        }

        $idempotencyKey = isset($options['idempotencyKey']) && is_string($options['idempotencyKey'])
            ? $options['idempotencyKey']
            : null;

        $response = $this->send($body, $idempotencyKey);

        return [
            'eventId' => $eventId,
            'response' => $response,
        ];
    }

    /**
     * List ingested events (`GET /v1/events`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/events', query: $query);
    }

    /**
     * Retrieve a single event by ID (`GET /v1/events/{eventId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function get(string $eventId, array $query = []): array
    {
        $id = $this->encodeSegment($eventId, 'eventId');

        return $this->requestArray('GET', "/v1/events/{$id}", query: $query);
    }

    /**
     * Restate an existing conversion event (`PATCH /v1/events/{eventId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function restate(string $eventId, array $payload): array
    {
        $id = $this->encodeSegment($eventId, 'eventId');

        return $this->requestArray('PATCH', "/v1/events/{$id}", body: $payload);
    }

    /**
     * Retract a conversion event (`DELETE /v1/events/{eventId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     */
    public function retract(string $eventId, array $query = []): mixed
    {
        $id = $this->encodeSegment($eventId, 'eventId');

        return $this->requestMixed('DELETE', "/v1/events/{$id}", query: $query);
    }

    /**
     * Retrieve event ingestion overview metrics (`GET /v1/events/overview`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function overview(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/events/overview', query: $query);
    }

    /**
     * Retrieve event match-quality and accuracy metrics (`GET /v1/events/accuracy`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function accuracy(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/events/accuracy', query: $query);
    }

    /**
     * List configured CAPI destinations (`GET /v1/events/destinations`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listDestinations(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/events/destinations', query: $query);
    }

    /**
     * Create a CAPI destination (`POST /v1/events/destinations`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createDestination(array $payload): array
    {
        return $this->requestArray('POST', '/v1/events/destinations', body: $payload);
    }

    /**
     * Delete a CAPI destination (`DELETE /v1/events/destinations/{destinationId}`).
     */
    public function deleteDestination(string $destinationId): mixed
    {
        $id = $this->encodeSegment($destinationId, 'destinationId');

        return $this->requestMixed('DELETE', "/v1/events/destinations/{$id}");
    }
}
