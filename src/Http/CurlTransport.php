<?php

declare(strict_types=1);

namespace Zumpo\Http;

use Zumpo\Exceptions\ZumpoConnectionException;

/**
 * Zero-dependency ext-curl HTTP transport with fail-closed response size bounds.
 */
final class CurlTransport implements HttpTransportInterface
{
    /**
     * Maximum response body size buffered in memory (10 MiB, fail-closed).
     */
    public const RESPONSE_READ_MAX_BYTES = 10 * 1024 * 1024;

    private readonly int $maxResponseBytes;

    public function __construct(int $maxResponseBytes = self::RESPONSE_READ_MAX_BYTES)
    {
        if ($maxResponseBytes <= 0) {
            throw new \InvalidArgumentException('maxResponseBytes must be a positive integer.');
        }
        $this->maxResponseBytes = $maxResponseBytes;
    }

    /**
     * @param array<string, string> $headers
     */
    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutMs = 30_000,
    ): HttpResponse {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new ZumpoConnectionException('Failed to initialize cURL session.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        /** @var array<string, list<string>> $responseHeaders */
        $responseHeaders = [];
        $responseBody = '';
        $receivedBytes = 0;
        $overflowed = false;
        $maxBytes = $this->maxResponseBytes;

        $options = [
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => min($timeoutMs, 10_000),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $length = strlen($line);
                $trimmed = trim($line);

                // Reset captured headers on interim status lines (e.g. HTTP/1.1 100 Continue).
                if (str_starts_with(strtoupper($trimmed), 'HTTP/')) {
                    $responseHeaders = [];

                    return $length;
                }

                $colonPos = strpos($trimmed, ':');
                if ($colonPos !== false) {
                    $key = strtolower(trim(substr($trimmed, 0, $colonPos)));
                    $val = trim(substr($trimmed, $colonPos + 1));
                    if ($key !== '') {
                        $responseHeaders[$key][] = $val;
                    }
                }

                return $length;
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $chunk) use (
                &$responseBody,
                &$receivedBytes,
                &$overflowed,
                $maxBytes,
            ): int {
                $chunkLen = strlen($chunk);
                $receivedBytes += $chunkLen;
                if ($receivedBytes > $maxBytes) {
                    $overflowed = true;

                    return 0;
                }
                $responseBody .= $chunk;

                return $chunkLen;
            },
        ];

        if ($body !== null) {
            $options[CURLOPT_POSTFIELDS] = $body;
        }

        curl_setopt_array($ch, $options);

        try {
            $ok = curl_exec($ch);
            $statusCode = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
        } finally {
            curl_close($ch);
        }

        if ($overflowed) {
            throw new ZumpoConnectionException(
                sprintf(
                    'The Zumpo API response (HTTP %d) exceeded %d bytes and was not read.',
                    $statusCode,
                    $this->maxResponseBytes,
                ),
            );
        }

        if ($ok === false || $errno !== 0) {
            throw new ZumpoConnectionException(
                sprintf('Could not reach the Zumpo API (%s): %s', $url, $error !== '' ? $error : 'cURL error ' . $errno),
            );
        }

        /** @var array<string, string|list<string>> $flatHeaders */
        $flatHeaders = [];
        foreach ($responseHeaders as $key => $values) {
            $flatHeaders[$key] = count($values) === 1 ? $values[0] : $values;
        }

        return new HttpResponse($statusCode, $flatHeaders, $responseBody);
    }
}
