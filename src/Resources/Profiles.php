<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Profile management endpoints (`/v1/profiles`).
 */
final class Profiles extends AbstractResource
{
    /**
     * List profiles (`GET /v1/profiles`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/profiles', query: $query);
    }

    /**
     * Create a new profile (`POST /v1/profiles`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/profiles', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Retrieve a profile by ID (`GET /v1/profiles/{profileId}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $profileId): array
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestArray('GET', "/v1/profiles/{$id}");
    }

    /**
     * Update a profile (`PUT /v1/profiles/{profileId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function update(string $profileId, array $payload): array
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestArray('PUT', "/v1/profiles/{$id}", body: $payload);
    }

    /**
     * Delete a profile (`DELETE /v1/profiles/{profileId}`).
     */
    public function delete(string $profileId): mixed
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestMixed('DELETE', "/v1/profiles/{$id}");
    }

    /**
     * Retrieve publishing limits for a profile (`GET /v1/profiles/{profileId}/limits`).
     *
     * @return array<string, mixed>
     */
    public function limits(string $profileId): array
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestArray('GET', "/v1/profiles/{$id}/limits");
    }

    /**
     * Pause scheduled publishing for a profile (`POST /v1/profiles/{profileId}/pause`).
     *
     * @return array<string, mixed>
     */
    public function pause(string $profileId): array
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestArray('POST', "/v1/profiles/{$id}/pause");
    }

    /**
     * Resume scheduled publishing for a profile (`POST /v1/profiles/{profileId}/resume`).
     *
     * @return array<string, mixed>
     */
    public function resume(string $profileId): array
    {
        $id = $this->encodeSegment($profileId, 'profileId');

        return $this->requestArray('POST', "/v1/profiles/{$id}/resume");
    }
}
