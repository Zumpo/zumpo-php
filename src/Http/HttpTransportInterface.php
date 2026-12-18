<?php

declare(strict_types=1);

namespace Zumpo\Http;

use Zumpo\Exceptions\ZumpoConnectionException;

/**
 * Pluggable HTTP transport contract for ZumpoClient.
 */
interface HttpTransportInterface
{
    /**
     * Send a single HTTP request and return the raw response.
     *
     * @param array<string, string> $headers
     *
     * @throws ZumpoConnectionException On network, DNS, TLS, timeout, or response-size failure.
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutMs = 30_000,
    ): HttpResponse;
}
