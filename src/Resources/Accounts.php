<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Connected social account endpoints (`/v1/accounts`).
 */
final class Accounts extends AbstractResource
{
    /**
     * List connected accounts (`GET /v1/accounts`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/accounts', query: $query);
    }

    /**
     * Retrieve a single connected account (`GET /v1/accounts/{id}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $accountId): array
    {
        $id = $this->encodeSegment($accountId, 'id');

        return $this->requestArray('GET', "/v1/accounts/{$id}");
    }

    /**
     * Update connected account settings (`PUT /v1/accounts/{accountId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function update(string $accountId, array $payload): array
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestArray('PUT', "/v1/accounts/{$id}", body: $payload);
    }

    /**
     * Move a connected account to another profile (`PATCH /v1/accounts/{accountId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function moveToProfile(string $accountId, array $payload): array
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestArray('PATCH', "/v1/accounts/{$id}", body: $payload);
    }

    /**
     * Delete a connected account (`DELETE /v1/accounts/{accountId}`).
     */
    public function delete(string $accountId): mixed
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestMixed('DELETE', "/v1/accounts/{$id}");
    }

    /**
     * Disconnect an account cleanly (`POST /v1/accounts/{id}/actions/disconnect`).
     *
     * @return array<string, mixed>
     */
    public function disconnect(string $accountId): array
    {
        $id = $this->encodeSegment($accountId, 'id');

        return $this->requestArray('POST', "/v1/accounts/{$id}/actions/disconnect");
    }

    /**
     * Check health for a single account (`GET /v1/accounts/{accountId}/health`).
     *
     * @return array<string, mixed>
     */
    public function health(string $accountId): array
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestArray('GET', "/v1/accounts/{$id}/health");
    }

    /**
     * Check health across all connected accounts (`GET /v1/accounts/health`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function allHealth(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/accounts/health', query: $query);
    }

    /**
     * Retrieve publishing capabilities for an account (`GET /v1/accounts/{accountId}/capabilities`).
     *
     * @return array<string, mixed>
     */
    public function capabilities(string $accountId): array
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestArray('GET', "/v1/accounts/{$id}/capabilities");
    }

    /**
     * Retrieve follower growth statistics (`GET /v1/accounts/follower-stats`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function followerStats(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/accounts/follower-stats', query: $query);
    }

    /**
     * Retrieve daily post usage for an account (`GET /v1/accounts/{accountId}/daily-post-usage`).
     *
     * @return array<string, mixed>
     */
    public function dailyPostUsage(string $accountId): array
    {
        $id = $this->encodeSegment($accountId, 'accountId');

        return $this->requestArray('GET', "/v1/accounts/{$id}/daily-post-usage");
    }
}
