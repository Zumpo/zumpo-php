<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Webhook endpoint management, delivery logs, and test dispatch endpoints (`/v1/webhooks`).
 */
final class WebhookEndpoints extends AbstractResource
{
    /**
     * List configured webhook endpoints (`GET /v1/webhooks`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/webhooks', query: $query);
    }

    /**
     * Create a webhook endpoint (`POST /v1/webhooks`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/webhooks', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Retrieve a webhook endpoint (`GET /v1/webhooks/{id}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $webhookId): array
    {
        $id = $this->encodeSegment($webhookId, 'id');

        return $this->requestArray('GET', "/v1/webhooks/{$id}");
    }

    /**
     * Delete a webhook endpoint (`DELETE /v1/webhooks/{id}`).
     */
    public function delete(string $webhookId): mixed
    {
        $id = $this->encodeSegment($webhookId, 'id');

        return $this->requestMixed('DELETE', "/v1/webhooks/{$id}");
    }

    /**
     * List delivery logs for a webhook endpoint (`GET /v1/webhooks/{id}/logs`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function deliveries(string $webhookId, array $query = []): array
    {
        $id = $this->encodeSegment($webhookId, 'id');

        return $this->requestArray('GET', "/v1/webhooks/{$id}/logs", query: $query);
    }

    /**
     * Dispatch a test webhook event to an endpoint (`POST /v1/webhooks/{id}/test`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function sendTest(string $webhookId, array $payload = []): array
    {
        $id = $this->encodeSegment($webhookId, 'id');

        return $this->requestArray('POST', "/v1/webhooks/{$id}/test", body: $payload === [] ? null : $payload);
    }

    /**
     * Retrieve signing credentials for a webhook endpoint (`GET /v1/webhooks/{webhookId}/credentials`).
     *
     * @return array<string, mixed>
     */
    public function credentials(string $webhookId): array
    {
        $id = $this->encodeSegment($webhookId, 'webhookId');

        return $this->requestArray('GET', "/v1/webhooks/{$id}/credentials");
    }

    /**
     * Retrieve workspace webhook settings (`GET /v1/webhooks/settings`).
     *
     * @return array<string, mixed>
     */
    public function getSettings(): array
    {
        return $this->requestArray('GET', '/v1/webhooks/settings');
    }

    /**
     * Update workspace webhook settings (`PUT /v1/webhooks/settings`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateSettings(array $payload): array
    {
        return $this->requestArray('PUT', '/v1/webhooks/settings', body: $payload);
    }

    /**
     * Redeliver a previously failed webhook event (`POST /v1/webhooks/logs/redeliver`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function redeliver(array $payload): array
    {
        return $this->requestArray('POST', '/v1/webhooks/logs/redeliver', body: $payload);
    }
}
