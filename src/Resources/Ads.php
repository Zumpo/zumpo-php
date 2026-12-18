<?php

declare(strict_types=1);

namespace Zumpo\Resources;

/**
 * Advertising accounts, campaigns, ads, leads, and conversions endpoints (`/v1/ads`).
 */
final class Ads extends AbstractResource
{
    /**
     * List ads (`GET /v1/ads`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function list(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/ads', query: $query);
    }

    /**
     * Retrieve a single ad (`GET /v1/ads/{adId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function get(string $adId, array $query = []): array
    {
        $id = $this->encodeSegment($adId, 'adId');

        return $this->requestArray('GET', "/v1/ads/{$id}", query: $query);
    }

    /**
     * Create a standalone ad (`POST /v1/ads/create`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function create(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/ads/create', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Boost an existing organic post (`POST /v1/ads/boost`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function boost(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/ads/boost', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Update an ad (`PUT /v1/ads/{adId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function update(string $adId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($adId, 'adId');

        return $this->requestArray('PUT', "/v1/ads/{$id}", body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Update an ad's delivery status (`PUT /v1/ads/{adId}/status`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateStatus(string $adId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($adId, 'adId');

        return $this->requestArray('PUT', "/v1/ads/{$id}/status", body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Delete an ad (`DELETE /v1/ads/{adId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     */
    public function delete(string $adId, array $query = [], ?string $idempotencyKey = null): mixed
    {
        $id = $this->encodeSegment($adId, 'adId');

        return $this->requestMixed('DELETE', "/v1/ads/{$id}", query: $query, idempotencyKey: $idempotencyKey);
    }

    /**
     * Retrieve analytics for an ad (`GET /v1/ads/{adId}/analytics`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function analytics(string $adId, array $query = []): array
    {
        $id = $this->encodeSegment($adId, 'adId');

        return $this->requestArray('GET', "/v1/ads/{$id}/analytics", query: $query);
    }

    /**
     * List connected ad accounts (`GET /v1/ads/accounts`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listAccounts(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/ads/accounts', query: $query);
    }

    /**
     * List ad campaigns (`GET /v1/ads/campaigns`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listCampaigns(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/ads/campaigns', query: $query);
    }

    /**
     * Create an ad campaign (`POST /v1/ads/campaigns`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function createCampaign(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/ads/campaigns', body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Retrieve ad campaign details (`GET /v1/ads/campaigns/{campaignId}`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function getCampaign(string $campaignId, array $query = []): array
    {
        $id = $this->encodeSegment($campaignId, 'campaignId');

        return $this->requestArray('GET', "/v1/ads/campaigns/{$id}", query: $query);
    }

    /**
     * Update an ad campaign (`PUT /v1/ads/campaigns/{campaignId}`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function updateCampaign(string $campaignId, array $payload, ?string $idempotencyKey = null): array
    {
        $id = $this->encodeSegment($campaignId, 'campaignId');

        return $this->requestArray('PUT', "/v1/ads/campaigns/{$id}", body: $payload, idempotencyKey: $idempotencyKey);
    }

    /**
     * Delete an ad campaign (`DELETE /v1/ads/campaigns/{campaignId}`).
     */
    public function deleteCampaign(string $campaignId, ?string $idempotencyKey = null): mixed
    {
        $id = $this->encodeSegment($campaignId, 'campaignId');

        return $this->requestMixed('DELETE', "/v1/ads/campaigns/{$id}", idempotencyKey: $idempotencyKey);
    }

    /**
     * List captured ad leads (`GET /v1/ads/leads`).
     *
     * @param array<string, string|int|float|bool|null> $query
     * @return array<string, mixed>
     */
    public function listLeads(array $query = []): array
    {
        return $this->requestArray('GET', '/v1/ads/leads', query: $query);
    }

    /**
     * Send ad platform conversions (`POST /v1/ads/conversions`).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function sendConversions(array $payload, ?string $idempotencyKey = null): array
    {
        return $this->requestArray('POST', '/v1/ads/conversions', body: $payload, idempotencyKey: $idempotencyKey);
    }
}
