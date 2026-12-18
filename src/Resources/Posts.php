<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Posts publishing, scheduling, approval, and lifecycle endpoints (`/v1/posts`).
 */
final class Posts extends AbstractResource
{
    /**
     * List posts (`GET /v1/posts`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/posts', query: $query);
    }

    /**
     * Create, schedule, or immediately publish a post (`POST /v1/posts`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/posts', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Create multiple posts in bulk (`POST /v1/posts/bulk`).
     *
     * @param array<string, mixed>                      $payload
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function createBulk(array $payload, array $query = [], ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/posts/bulk', query: $query, body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Retrieve a single post by ID (`GET /v1/posts/{postId}`).
     *
     * @return array<string, mixed>
     */
    public function get(string $postId): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('GET', "/v1/posts/{$id}");
    }

    /**
     * Update a post (`PUT /v1/posts/{postId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function update(string $postId, array $payload): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('PUT', "/v1/posts/{$id}", body: $payload);
    }

    /**
     * Delete a post (`DELETE /v1/posts/{postId}`).
     */
    public function delete(string $postId): mixed
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestMixed('DELETE', "/v1/posts/{$id}");
    }

    /**
     * Retry failed publishing targets on a post (`POST /v1/posts/{postId}/retry`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function retry(string $postId, array $payload = []): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('POST', "/v1/posts/{$id}/retry", body: $payload === [] ? null : $payload);
    }

    /**
     * Unpublish a published post (`POST /v1/posts/{postId}/unpublish`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function unpublish(string $postId, array $payload = []): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('POST', "/v1/posts/{$id}/unpublish", body: $payload === [] ? null : $payload);
    }

    /**
     * Approve a post awaiting review (`POST /v1/posts/{postId}/approve`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function approve(string $postId, array $payload = []): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('POST', "/v1/posts/{$id}/approve", body: $payload === [] ? null : $payload);
    }

    /**
     * Reject a post awaiting review (`POST /v1/posts/{postId}/reject`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function reject(string $postId, array $payload = []): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('POST', "/v1/posts/{$id}/reject", body: $payload === [] ? null : $payload);
    }

    /**
     * Recycle an existing post (`POST /v1/posts/{id}/recycle`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function recycle(string $postId, array $payload = [], ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($postId, 'id');

        return $this->requestArray(
            'POST',
            "/v1/posts/{$id}/recycle",
            body: $payload === [] ? null : $payload,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Cancel pending targets for a post (`POST /v1/posts/{id}/cancel-pending`).
     *
     * @return array<string, mixed>
     */
    public function cancelPending(string $postId): array
    {
        $id = $this->encodeSegment($postId, 'id');

        return $this->requestArray('POST', "/v1/posts/{$id}/cancel-pending");
    }
}
