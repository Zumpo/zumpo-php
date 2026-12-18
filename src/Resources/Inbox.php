<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Unified social inbox conversations, messages, comments, reviews, and mentions (`/v1/inbox`).
 */
final class Inbox extends AbstractResource
{
    /**
     * List inbox conversations (`GET /v1/inbox/conversations`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listConversations(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/inbox/conversations', query: $query);
    }

    /**
     * Retrieve a conversation by ID (`GET /v1/inbox/conversations/{conversationId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function getConversation(string $conversationId, array $query = []): array
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestArray('GET', "/v1/inbox/conversations/{$id}", query: $query);
    }

    /**
     * Update a conversation (`PUT /v1/inbox/conversations/{conversationId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateConversation(string $conversationId, array $payload): array
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestArray('PUT', "/v1/inbox/conversations/{$id}", body: $payload);
    }

    /**
     * Delete a conversation (`DELETE /v1/inbox/conversations/{conversationId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     */
    public function deleteConversation(string $conversationId, array $query = []): mixed
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestMixed('DELETE', "/v1/inbox/conversations/{$id}", query: $query);
    }

    /**
     * List messages inside a conversation (`GET /v1/inbox/conversations/{conversationId}/messages`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listMessages(string $conversationId, array $query = []): array
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestArray('GET', "/v1/inbox/conversations/{$id}/messages", query: $query);
    }

    /**
     * Send a message in a conversation (`POST /v1/inbox/conversations/{conversationId}/messages`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function sendMessage(string $conversationId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestArray(
            'POST',
            "/v1/inbox/conversations/{$id}/messages",
            body: $payload,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * Mark a conversation as read (`POST /v1/inbox/conversations/{conversationId}/read`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function markConversationRead(string $conversationId, array $payload = []): array
    {
        $id = $this->encodeSegment($conversationId, 'conversationId');

        return $this->requestArray(
            'POST',
            "/v1/inbox/conversations/{$id}/read",
            body: $payload === [] ? null : $payload,
        );
    }

    /**
     * Retrieve unread inbox conversation count (`GET /v1/inbox/unread-count`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function unreadCount(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/inbox/unread-count', query: $query);
    }

    /**
     * List social post comments (`GET /v1/inbox/comments`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listComments(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/inbox/comments', query: $query);
    }

    /**
     * List comments for a specific post (`GET /v1/inbox/comments/{postId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function getPostComments(string $postId, array $query = []): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('GET', "/v1/inbox/comments/{$id}", query: $query);
    }

    /**
     * Reply to comments on a post (`POST /v1/inbox/comments/{postId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function replyToPost(string $postId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($postId, 'postId');

        return $this->requestArray('POST', "/v1/inbox/comments/{$id}", body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * List customer reviews (`GET /v1/inbox/reviews`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listReviews(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/inbox/reviews', query: $query);
    }

    /**
     * Reply to a review (`POST /v1/inbox/reviews/{reviewId}/reply`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function replyToReview(string $reviewId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($reviewId, 'reviewId');

        return $this->requestArray(
            'POST',
            "/v1/inbox/reviews/{$id}/reply",
            body: $payload,
            idempotencyKey: $idempotencyKey,
        );
    }

    /**
     * List social mentions (`GET /v1/inbox/mentions`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listMentions(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/inbox/mentions', query: $query);
    }
}
