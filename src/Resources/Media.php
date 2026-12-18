<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Media upload preparation, presigned URLs, completion, and upload links (`/v1/media`).
 */
final class Media extends AbstractResource
{
    /**
     * Prepare a media upload (`POST /v1/media/prepare`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function prepare(array $payload): array
    {
        return $this->requestArray('POST', '/v1/media/prepare', body: $payload);
    }

    /**
     * Request a presigned upload URL (`POST /v1/media/presign`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function presign(array $payload): array
    {
        return $this->requestArray('POST', '/v1/media/presign', body: $payload);
    }

    /**
     * Mark a presigned upload as completed (`POST /v1/media/{id}/complete`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function complete(string $mediaId, array $payload = []): array
    {
        $id = $this->encodeSegment($mediaId, 'id');

        return $this->requestArray('POST', "/v1/media/{$id}/complete", body: $payload === [] ? null : $payload);
    }

    /**
     * Delete a media object (`DELETE /v1/media/{id}`).
     */
    public function delete(string $mediaId): mixed
    {
        $id = $this->encodeSegment($mediaId, 'id');

        return $this->requestMixed('DELETE', "/v1/media/{$id}");
    }

    /**
     * Create a shareable media upload link (`POST /v1/media/upload-links`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createUploadLink(array $payload): array
    {
        return $this->requestArray('POST', '/v1/media/upload-links', body: $payload);
    }

    /**
     * Retrieve a media upload link (`GET /v1/media/upload-links/{uploadLinkId}`).
     *
     * @return array<string, mixed>
     */
    public function getUploadLink(string $uploadLinkId): array
    {
        $id = $this->encodeSegment($uploadLinkId, 'uploadLinkId');

        return $this->requestArray('GET', "/v1/media/upload-links/{$id}");
    }
}
