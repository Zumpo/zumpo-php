<?php

declare(strict_types=1);

/**
 * Zero-dependency executable test suite for zumpo/zumpo-php.
 *
 * Run with: php tests/run.php
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'Zumpo\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/../src/' . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

use Zumpo\Exceptions\ZumpoApiException;
use Zumpo\Exceptions\ZumpoConnectionException;
use Zumpo\Exceptions\ZumpoException;
use Zumpo\Exceptions\ZumpoSignatureException;
use Zumpo\Http\HttpResponse;
use Zumpo\Http\HttpTransportInterface;
use Zumpo\Webhooks\WebhookSignature;
use Zumpo\ZumpoClient;

final class MockTransport implements HttpTransportInterface
{
    /** @var list<HttpResponse|ZumpoConnectionException> */
    private array $queue = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeoutMs: int}> */
    public array $requests = [];

    public function push(HttpResponse|ZumpoConnectionException ...$items): void
    {
        foreach ($items as $item) {
            $this->queue[] = $item;
        }
    }

    public function pushJson(int $statusCode, mixed $payload, array $headers = []): void
    {
        $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR);
        $this->queue[] = new HttpResponse($statusCode, array_merge(['content-type' => 'application/json'], $headers), $body);
    }

    public function send(
        string $method,
        string $url,
        array $headers = [],
        ?string $body = null,
        int $timeoutMs = 30_000,
    ): HttpResponse {
        $this->requests[] = [
            'method' => $method,
            'url' => $url,
            'headers' => $headers,
            'body' => $body,
            'timeoutMs' => $timeoutMs,
        ];

        if ($this->queue === []) {
            throw new RuntimeException(sprintf('MockTransport queue empty for %s %s', $method, $url));
        }

        $next = array_shift($this->queue);
        if ($next instanceof ZumpoConnectionException) {
            throw $next;
        }

        return $next;
    }

    /**
     * @return array{method: string, url: string, headers: array<string, string>, body: ?string, timeoutMs: int}
     */
    public function lastRequest(): array
    {
        if ($this->requests === []) {
            throw new RuntimeException('No requests recorded.');
        }

        return $this->requests[count($this->requests) - 1];
    }
}

$passed = 0;
$failed = 0;

function assertSameValue(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        $detail = $message !== '' ? $message . ': ' : '';
        throw new RuntimeException(sprintf(
            '%sexpected %s, got %s',
            $detail,
            var_export($expected, true),
            var_export($actual, true),
        ));
    }
}

function assertTrue(bool $condition, string $message = 'Expected true'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function assertFalse(bool $condition, string $message = 'Expected false'): void
{
    if ($condition) {
        throw new RuntimeException($message);
    }
}

/**
 * @template T of Throwable
 * @param class-string<T> $exceptionClass
 * @return T
 */
function assertThrows(string $exceptionClass, callable $fn, ?string $expectedSubstring = null): Throwable
{
    try {
        $fn();
    } catch (Throwable $e) {
        if (!$e instanceof $exceptionClass) {
            throw new RuntimeException(sprintf(
                'Expected exception %s, got %s: %s',
                $exceptionClass,
                $e::class,
                $e->getMessage(),
            ));
        }
        if ($expectedSubstring !== null && !str_contains($e->getMessage(), $expectedSubstring)) {
            throw new RuntimeException(sprintf(
                'Expected message containing "%s", got "%s"',
                $expectedSubstring,
                $e->getMessage(),
            ));
        }

        return $e;
    }

    throw new RuntimeException(sprintf('Expected exception %s to be thrown, but none was thrown.', $exceptionClass));
}

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  [PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  [FAIL] {$name}\n";
        echo "         " . $e->getMessage() . "\n";
    }
}

echo "Running zumpo-php test suite (PHP " . PHP_VERSION . ")...\n\n";

// ---------------------------------------------------------------------------
// 1. Client construction & URL normalization
// ---------------------------------------------------------------------------
test('Client validates constructor arguments strictly', static function (): void {
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('   '));
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('sk_live_test', ''));
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('sk_live_test', maxRetries: -1));
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('sk_live_test', maxRetries: 11));
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('sk_live_test', timeoutMs: 500));
    assertThrows(InvalidArgumentException::class, static fn () => new ZumpoClient('sk_live_test', timeoutMs: 700_000));
});

test('Client normalizes baseUrl with or without trailing /v1 and serializes query params', static function (): void {
    $transport = new MockTransport();
    $transport->pushJson(200, ['data' => []]);
    $transport->pushJson(200, ['data' => []]);

    $clientA = new ZumpoClient('sk_live_abc', baseUrl: 'https://api.zumpo.io/', transport: $transport);
    $clientA->request('GET', '/v1/posts', [
        'query' => [
            'limit' => 25,
            'includeHidden' => true,
            'cursor' => null,
            'platform' => 'instagram',
        ],
    ]);

    $clientB = new ZumpoClient('sk_live_abc', baseUrl: 'https://api.zumpo.io/v1/', transport: $transport);
    $clientB->request('GET', '/v1/posts', ['query' => ['includeHidden' => false]]);

    assertSameValue(
        'https://api.zumpo.io/v1/posts?limit=25&includeHidden=true&platform=instagram',
        $transport->requests[0]['url'],
    );
    assertSameValue('Bearer sk_live_abc', $transport->requests[0]['headers']['Authorization']);
    assertSameValue('application/json', $transport->requests[0]['headers']['Accept']);
    assertFalse(array_key_exists('Idempotency-Key', $transport->requests[0]['headers']), 'GET must not send Idempotency-Key');

    assertSameValue(
        'https://api.zumpo.io/v1/posts?includeHidden=false',
        $transport->requests[1]['url'],
    );
});

// ---------------------------------------------------------------------------
// 2. Idempotency-Key & Retry-After / 429 / 503 / 504 backoff
// ---------------------------------------------------------------------------
test('Mutating requests auto-generate a UUID v4 Idempotency-Key and reuse it across 429 Retry-After retries', static function (): void {
    $transport = new MockTransport();
    $sleeps = [];

    $transport->push(
        new HttpResponse(429, ['Retry-After' => '3'], json_encode([
            'error' => 'Rate limit exceeded',
            'type' => 'rate_limit_error',
            'code' => 'rate_limited',
            'requestId' => 'req_rate_1',
        ], JSON_THROW_ON_ERROR)),
        new HttpResponse(503, ['Retry-After' => '45'], json_encode([
            'error' => 'Service temporarily unavailable',
            'type' => 'api_error',
            'code' => 'service_unavailable',
        ], JSON_THROW_ON_ERROR)),
        new HttpResponse(201, ['content-type' => 'application/json'], json_encode([
            'id' => 'post_123',
            'status' => 'scheduled',
        ], JSON_THROW_ON_ERROR)),
    );

    $client = new ZumpoClient(
        apiKey: 'sk_live_retry',
        maxRetries: 2,
        transport: $transport,
        sleep: static function (int $ms) use (&$sleeps): void {
            $sleeps[] = $ms;
        },
    );

    $result = $client->posts()->create(['content' => 'Hello Zumpo', 'publishNow' => true]);

    assertSameValue('post_123', $result['id']);
    assertSameValue(3, count($transport->requests));

    // Retry-After: 3 -> 3000 ms; Retry-After: 45 -> clamped to MAXIMUM_BACKOFF_MS (20000 ms)
    assertSameValue([3000, 20000], $sleeps);

    $key0 = $transport->requests[0]['headers']['Idempotency-Key'] ?? '';
    $key1 = $transport->requests[1]['headers']['Idempotency-Key'] ?? '';
    $key2 = $transport->requests[2]['headers']['Idempotency-Key'] ?? '';

    assertTrue(
        preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}\z/', $key0) === 1,
        'Auto-generated Idempotency-Key must be UUID v4',
    );
    assertSameValue($key0, $key1, 'Idempotency-Key must stay identical on retry 1');
    assertSameValue($key0, $key2, 'Idempotency-Key must stay identical on retry 2');
    assertSameValue($transport->requests[0]['body'], $transport->requests[2]['body'], 'Body bytes must stay identical across retries');
});

test('Caller-provided Idempotency-Key is preserved and 504 retries use exponential backoff', static function (): void {
    $transport = new MockTransport();
    $sleeps = [];

    $transport->push(
        new HttpResponse(504, [], '{"error":"Gateway timeout","code":"gateway_timeout"}'),
        new HttpResponse(200, [], '{"id":"post_ok"}'),
    );

    $client = new ZumpoClient(
        apiKey: 'sk_live_test',
        maxRetries: 2,
        transport: $transport,
        sleep: static function (int $ms) use (&$sleeps): void {
            $sleeps[] = $ms;
        },
    );

    $res = $client->posts()->create(['content' => 'Launch day'], idempotencyKey: 'order-launch-001');
    assertSameValue('post_ok', $res['id']);
    assertSameValue('order-launch-001', $transport->requests[0]['headers']['Idempotency-Key']);
    assertSameValue('order-launch-001', $transport->requests[1]['headers']['Idempotency-Key']);
    assertSameValue(1, count($sleeps));
    assertTrue($sleeps[0] >= 250 && $sleeps[0] <= 312, 'First exponential backoff with jitter must be in [250, 312] ms');
});

test('HTTP-date Retry-After header is parsed accurately', static function (): void {
    $now = 1_785_600_000;
    $futureDate = gmdate('D, d M Y H:i:s', $now + 7) . ' GMT';
    $response = new HttpResponse(429, ['retry-after' => $futureDate], '{}');
    assertSameValue(7000, $response->retryAfterMs($now));

    $pastDate = gmdate('D, d M Y H:i:s', $now - 10) . ' GMT';
    $pastResponse = new HttpResponse(429, ['retry-after' => $pastDate], '{}');
    assertSameValue(0, $pastResponse->retryAfterMs($now));
});

test('Connection errors retry up to maxRetries and throw ZumpoConnectionException when exhausted', static function (): void {
    $transport = new MockTransport();
    $sleeps = [];
    $transport->push(
        new ZumpoConnectionException('Connection reset'),
        new ZumpoConnectionException('DNS timeout'),
        new ZumpoConnectionException('Still unreachable'),
    );

    $client = new ZumpoClient(
        apiKey: 'sk_live_test',
        maxRetries: 2,
        transport: $transport,
        sleep: static function (int $ms) use (&$sleeps): void {
            $sleeps[] = $ms;
        },
    );

    $err = assertThrows(ZumpoConnectionException::class, static fn () => $client->accounts()->list(), 'Still unreachable');
    assertTrue($err instanceof ZumpoException);
    assertSameValue(3, count($transport->requests));
    assertSameValue(2, count($sleeps));
});

// ---------------------------------------------------------------------------
// 3. Error parsing & non-retryable 4xx behavior
// ---------------------------------------------------------------------------
test('Non-retryable 4xx fails immediately without retrying and preserves full Zumpo error envelope', static function (): void {
    $transport = new MockTransport();
    $sleeps = [];
    $transport->pushJson(422, [
        'error' => 'Content exceeds platform character limit',
        'type' => 'validation_error',
        'code' => 'content_too_long',
        'param' => 'content',
        'requestId' => 'req_val_99',
        'docUrl' => 'https://docs.zumpo.io/errors/content_too_long',
        'details' => ['maxLength' => 280, 'actualLength' => 410],
        'platform' => 'twitter',
        'platformError' => ['status' => 403, 'title' => 'Forbidden'],
    ]);

    $client = new ZumpoClient(
        apiKey: 'sk_live_test',
        maxRetries: 3,
        transport: $transport,
        sleep: static function (int $ms) use (&$sleeps): void {
            $sleeps[] = $ms;
        },
    );

    $err = assertThrows(ZumpoApiException::class, static fn () => $client->posts()->create(['content' => str_repeat('a', 410)]));

    assertSameValue(1, count($transport->requests), '422 must not be retried');
    assertSameValue([], $sleeps);
    assertSameValue(422, $err->status);
    assertSameValue('validation_error', $err->type);
    assertSameValue('content_too_long', $err->errorCode);
    assertSameValue('Content exceeds platform character limit', $err->getMessage());
    assertSameValue('content', $err->param);
    assertSameValue('req_val_99', $err->requestId);
    assertSameValue('https://docs.zumpo.io/errors/content_too_long', $err->docUrl);
    assertSameValue(['maxLength' => 280, 'actualLength' => 410], $err->details);
    assertSameValue('twitter', $err->platform);
    assertSameValue(['status' => 403, 'title' => 'Forbidden'], $err->platformError);
    assertFalse($err->isRetryable());
});

test('Non-JSON proxy HTML 502 error body is parsed cleanly into ZumpoApiException', static function (): void {
    $transport = new MockTransport();
    $transport->push(new HttpResponse(502, ['content-type' => 'text/html'], '<html><body>502 Bad Gateway</body></html>'));

    $client = new ZumpoClient('sk_live_test', maxRetries: 0, transport: $transport);
    $err = assertThrows(ZumpoApiException::class, static fn () => $client->profiles()->list());

    assertSameValue(502, $err->status);
    assertSameValue('api_error', $err->type);
    assertSameValue('unknown_error', $err->errorCode);
    assertSameValue('<html><body>502 Bad Gateway</body></html>', $err->getMessage());
    assertTrue($err->isRetryable());
});

// ---------------------------------------------------------------------------
// 4. Golden HMAC-SHA256 Webhook Verification Vectors
// ---------------------------------------------------------------------------
// Cross-runtime golden vector verified identically against Node.js `node:crypto`
// and `libs/sdk/test/webhooks.test.ts`:
const GOLDEN_SECRET = 'whsec_test_secret';
const GOLDEN_TS = 1_785_600_000;
const GOLDEN_BODY = '{"id":"evt_1","type":"post.published","createdAt":"2026-07-31T12:00:00.000Z","data":{"postId":"p1"}}';
const GOLDEN_SIG = '46d38309c67162bb20072b75a6d51f85e0f4468af48291655fefef31e82bbba6';

test('WebhookSignature matches Node.js golden HMAC-SHA256 vector exactly', static function (): void {
    assertSameValue(GOLDEN_SIG, WebhookSignature::compute(GOLDEN_SECRET, GOLDEN_TS, GOLDEN_BODY));

    assertTrue(WebhookSignature::verify(
        rawBody: GOLDEN_BODY,
        signature: GOLDEN_SIG,
        timestamp: (string) GOLDEN_TS,
        secret: GOLDEN_SECRET,
        toleranceSeconds: 300,
        nowSeconds: GOLDEN_TS,
    ));

    $event = WebhookSignature::constructEvent(
        rawBody: GOLDEN_BODY,
        headers: [
            'X-Zumpo-Signature' => GOLDEN_SIG,
            'X-Zumpo-Timestamp' => (string) GOLDEN_TS,
            'X-Zumpo-Event-Id' => 'evt_1',
        ],
        secret: GOLDEN_SECRET,
        toleranceSeconds: 300,
        nowSeconds: GOLDEN_TS,
    );

    assertSameValue('evt_1', $event['id']);
    assertSameValue('post.published', $event['type']);
    assertSameValue('p1', $event['data']['postId']);
});

test('WebhookSignature rejects tampered body, wrong secret, and mismatched timestamp', static function (): void {
    // Tampered body (single trailing space)
    assertFalse(WebhookSignature::verify(
        rawBody: GOLDEN_BODY . ' ',
        signature: GOLDEN_SIG,
        timestamp: GOLDEN_TS,
        secret: GOLDEN_SECRET,
        nowSeconds: GOLDEN_TS,
    ));

    // Wrong secret
    assertFalse(WebhookSignature::verify(
        rawBody: GOLDEN_BODY,
        signature: GOLDEN_SIG,
        timestamp: GOLDEN_TS,
        secret: 'whsec_wrong_secret',
        nowSeconds: GOLDEN_TS,
    ));

    // Different timestamp than the one signed
    assertFalse(WebhookSignature::verify(
        rawBody: GOLDEN_BODY,
        signature: GOLDEN_SIG,
        timestamp: GOLDEN_TS + 1,
        secret: GOLDEN_SECRET,
        nowSeconds: GOLDEN_TS + 1,
    ));

    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(
            rawBody: GOLDEN_BODY . ' ',
            headers: [
                'x-zumpo-signature' => GOLDEN_SIG,
                'x-zumpo-timestamp' => (string) GOLDEN_TS,
            ],
            secret: GOLDEN_SECRET,
            nowSeconds: GOLDEN_TS,
        ),
        'signature does not match',
    );
});

test('WebhookSignature enforces bidirectional ±300s replay tolerance window (expired and future)', static function (): void {
    // Exact ±300s boundaries MUST pass
    assertTrue(WebhookSignature::verify(GOLDEN_BODY, GOLDEN_SIG, GOLDEN_TS, GOLDEN_SECRET, 300, GOLDEN_TS + 300));
    assertTrue(WebhookSignature::verify(GOLDEN_BODY, GOLDEN_SIG, GOLDEN_TS, GOLDEN_SECRET, 300, GOLDEN_TS - 300));

    // Expired (+301s) MUST fail
    assertFalse(WebhookSignature::verify(GOLDEN_BODY, GOLDEN_SIG, GOLDEN_TS, GOLDEN_SECRET, 300, GOLDEN_TS + 301));
    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(
            GOLDEN_BODY,
            ['x-zumpo-signature' => GOLDEN_SIG, 'x-zumpo-timestamp' => (string) GOLDEN_TS],
            GOLDEN_SECRET,
            300,
            GOLDEN_TS + 600,
        ),
        'outside the tolerance window',
    );

    // Future (-301s) MUST fail
    assertFalse(WebhookSignature::verify(GOLDEN_BODY, GOLDEN_SIG, GOLDEN_TS, GOLDEN_SECRET, 300, GOLDEN_TS - 301));
    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(
            GOLDEN_BODY,
            ['x-zumpo-signature' => GOLDEN_SIG, 'x-zumpo-timestamp' => (string) GOLDEN_TS],
            GOLDEN_SECRET,
            300,
            GOLDEN_TS - 600,
        ),
        'outside the tolerance window',
    );
});

test('WebhookSignature supports zero-downtime secret rotation via verifyAny and constructEvent array', static function (): void {
    $newSecret = 'whsec_rotated_next';
    $newSig = WebhookSignature::compute($newSecret, GOLDEN_TS, GOLDEN_BODY);

    assertTrue(WebhookSignature::verifyAny(GOLDEN_BODY, GOLDEN_SIG, GOLDEN_TS, [$newSecret, GOLDEN_SECRET], 300, GOLDEN_TS));
    assertTrue(WebhookSignature::verifyAny(GOLDEN_BODY, $newSig, GOLDEN_TS, [$newSecret, GOLDEN_SECRET], 300, GOLDEN_TS));
    assertFalse(WebhookSignature::verifyAny(GOLDEN_BODY, $newSig, GOLDEN_TS, ['whsec_other_1', 'whsec_other_2'], 300, GOLDEN_TS));

    $event = WebhookSignature::constructEvent(
        rawBody: GOLDEN_BODY,
        headers: [
            // Array-valued headers match Laravel/Symfony $request->headers->all()
            'x-zumpo-signature' => [$newSig],
            'x-zumpo-timestamp' => [(string) GOLDEN_TS],
        ],
        secret: [GOLDEN_SECRET, $newSecret],
        nowSeconds: GOLDEN_TS,
    );
    assertSameValue('evt_1', $event['id']);
});

test('WebhookSignature strictly rejects prefixed, uppercase, malformed signatures, bad timestamps, missing headers, and invalid JSON', static function (): void {
    $badSignatures = [
        '',
        'sha256=' . GOLDEN_SIG,
        'v1=' . GOLDEN_SIG,
        't=' . GOLDEN_TS . ',v1=' . GOLDEN_SIG,
        strtoupper(GOLDEN_SIG),
        substr(GOLDEN_SIG, 0, 63),
        GOLDEN_SIG . '0',
        str_repeat('z', 64),
    ];
    foreach ($badSignatures as $badSig) {
        assertFalse(
            WebhookSignature::verify(GOLDEN_BODY, $badSig, GOLDEN_TS, GOLDEN_SECRET, 300, GOLDEN_TS),
            'Must reject malformed signature: ' . $badSig,
        );
    }

    $badTimestamps = ['', ' ', 'abc', '1785600000.5', ' 1785600000', '1785600000 ', '-1', '+1785600000', '1e9'];
    foreach ($badTimestamps as $badTs) {
        assertFalse(
            WebhookSignature::verify(GOLDEN_BODY, GOLDEN_SIG, $badTs, GOLDEN_SECRET, 300, GOLDEN_TS),
            'Must reject malformed timestamp: ' . $badTs,
        );
    }

    // Missing headers
    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(GOLDEN_BODY, ['x-zumpo-timestamp' => (string) GOLDEN_TS], GOLDEN_SECRET, 300, GOLDEN_TS),
        'Missing x-zumpo-signature header',
    );
    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(GOLDEN_BODY, ['x-zumpo-signature' => GOLDEN_SIG], GOLDEN_SECRET, 300, GOLDEN_TS),
        'Missing x-zumpo-timestamp header',
    );

    // Valid signature but invalid JSON body
    $badJson = '{not valid json';
    $validSigForBadJson = WebhookSignature::compute(GOLDEN_SECRET, GOLDEN_TS, $badJson);
    assertThrows(
        ZumpoSignatureException::class,
        static fn () => WebhookSignature::constructEvent(
            $badJson,
            ['x-zumpo-signature' => $validSigForBadJson, 'x-zumpo-timestamp' => (string) GOLDEN_TS],
            GOLDEN_SECRET,
            300,
            GOLDEN_TS,
        ),
        'not valid JSON',
    );
});

// ---------------------------------------------------------------------------
// 5. Verified Resource Endpoints (Posts, Accounts, Profiles, Events, Ads, Inbox, Media, Webhooks)
// ---------------------------------------------------------------------------
test('Posts resource maps to exact verified /v1/posts OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->posts()->list(['status' => 'scheduled', 'limit' => 10]), 'GET', 'https://api.zumpo.io/v1/posts?status=scheduled&limit=10'],
        [fn () => $c->posts()->create(['content' => 'Hi']), 'POST', 'https://api.zumpo.io/v1/posts'],
        [fn () => $c->posts()->createBulk(['posts' => []], ['dryRun' => true]), 'POST', 'https://api.zumpo.io/v1/posts/bulk?dryRun=true'],
        [fn () => $c->posts()->get('post/1'), 'GET', 'https://api.zumpo.io/v1/posts/post%2F1'],
        [fn () => $c->posts()->update('p1', ['content' => 'Updated']), 'PUT', 'https://api.zumpo.io/v1/posts/p1'],
        [fn () => $c->posts()->delete('p1'), 'DELETE', 'https://api.zumpo.io/v1/posts/p1'],
        [fn () => $c->posts()->retry('p1'), 'POST', 'https://api.zumpo.io/v1/posts/p1/retry'],
        [fn () => $c->posts()->unpublish('p1'), 'POST', 'https://api.zumpo.io/v1/posts/p1/unpublish'],
        [fn () => $c->posts()->approve('p1'), 'POST', 'https://api.zumpo.io/v1/posts/p1/approve'],
        [fn () => $c->posts()->reject('p1', ['reason' => 'typo']), 'POST', 'https://api.zumpo.io/v1/posts/p1/reject'],
        [fn () => $c->posts()->recycle('p1'), 'POST', 'https://api.zumpo.io/v1/posts/p1/recycle'],
        [fn () => $c->posts()->cancelPending('p1'), 'POST', 'https://api.zumpo.io/v1/posts/p1/cancel-pending'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Accounts resource maps to exact verified /v1/accounts OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->accounts()->list(['platform' => 'instagram']), 'GET', 'https://api.zumpo.io/v1/accounts?platform=instagram'],
        [fn () => $c->accounts()->get('acc_1'), 'GET', 'https://api.zumpo.io/v1/accounts/acc_1'],
        [fn () => $c->accounts()->update('acc_1', ['displayName' => 'Brand']), 'PUT', 'https://api.zumpo.io/v1/accounts/acc_1'],
        [fn () => $c->accounts()->moveToProfile('acc_1', ['profileId' => 'prof_2']), 'PATCH', 'https://api.zumpo.io/v1/accounts/acc_1'],
        [fn () => $c->accounts()->delete('acc_1'), 'DELETE', 'https://api.zumpo.io/v1/accounts/acc_1'],
        [fn () => $c->accounts()->disconnect('acc_1'), 'POST', 'https://api.zumpo.io/v1/accounts/acc_1/actions/disconnect'],
        [fn () => $c->accounts()->health('acc_1'), 'GET', 'https://api.zumpo.io/v1/accounts/acc_1/health'],
        [fn () => $c->accounts()->allHealth(['profileId' => 'prof_1']), 'GET', 'https://api.zumpo.io/v1/accounts/health?profileId=prof_1'],
        [fn () => $c->accounts()->capabilities('acc_1'), 'GET', 'https://api.zumpo.io/v1/accounts/acc_1/capabilities'],
        [fn () => $c->accounts()->followerStats(['granularity' => 'daily']), 'GET', 'https://api.zumpo.io/v1/accounts/follower-stats?granularity=daily'],
        [fn () => $c->accounts()->dailyPostUsage('acc_1'), 'GET', 'https://api.zumpo.io/v1/accounts/acc_1/daily-post-usage'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Profiles resource maps to exact verified /v1/profiles OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->profiles()->list(['limit' => 20]), 'GET', 'https://api.zumpo.io/v1/profiles?limit=20'],
        [fn () => $c->profiles()->create(['name' => 'Main Brand']), 'POST', 'https://api.zumpo.io/v1/profiles'],
        [fn () => $c->profiles()->get('prof_1'), 'GET', 'https://api.zumpo.io/v1/profiles/prof_1'],
        [fn () => $c->profiles()->update('prof_1', ['name' => 'Renamed']), 'PUT', 'https://api.zumpo.io/v1/profiles/prof_1'],
        [fn () => $c->profiles()->delete('prof_1'), 'DELETE', 'https://api.zumpo.io/v1/profiles/prof_1'],
        [fn () => $c->profiles()->limits('prof_1'), 'GET', 'https://api.zumpo.io/v1/profiles/prof_1/limits'],
        [fn () => $c->profiles()->pause('prof_1'), 'POST', 'https://api.zumpo.io/v1/profiles/prof_1/pause'],
        [fn () => $c->profiles()->resume('prof_1'), 'POST', 'https://api.zumpo.io/v1/profiles/prof_1/resume'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Events resource (including CAPI track() helper) maps to exact verified /v1/events OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    // Ergonomic CAPI track() helper
    $t->pushJson(202, ['accepted' => 1]);
    $tracked = $c->events()->track(
        profileId: 'prof_shop',
        eventName: 'Purchase',
        event: [
            'orderId' => 'wc_order_42',
            'eventTime' => 1_785_600_000,
            'value' => 149.99,
            'currency' => 'USD',
            'user' => [
                'email' => 'buyer@example.com',
                'ip' => '203.0.113.10',
                'clickIds' => ['fbp' => 'fb.1.1785600000.123456'],
            ],
        ],
        options: ['idempotencyKey' => 'idem_wc_42'],
    );
    assertSameValue('wc_order_42', $tracked['eventId']);
    assertSameValue(1, $tracked['response']['accepted']);
    $trackReq = $t->lastRequest();
    assertSameValue('POST', $trackReq['method']);
    assertSameValue('https://api.zumpo.io/v1/events', $trackReq['url']);
    assertSameValue('idem_wc_42', $trackReq['headers']['Idempotency-Key']);
    $decodedTrackBody = json_decode((string) $trackReq['body'], true, 512, JSON_THROW_ON_ERROR);
    assertSameValue('prof_shop', $decodedTrackBody['profileId']);
    assertSameValue('Purchase', $decodedTrackBody['events'][0]['eventName']);
    assertSameValue('203.0.113.10', $decodedTrackBody['events'][0]['user']['ipAddress']);

    // Guard against pre-hashed SHA-256 email
    assertThrows(
        InvalidArgumentException::class,
        static fn () => $c->events()->track('prof_shop', 'Purchase', [
            'user' => ['email' => hash('sha256', 'buyer@example.com')],
        ]),
        'SHA-256',
    );

    $cases = [
        [fn () => $c->events()->send(['profileId' => 'prof_shop', 'events' => []]), 'POST', 'https://api.zumpo.io/v1/events'],
        [fn () => $c->events()->list(['profileId' => 'prof_shop', 'limit' => 50]), 'GET', 'https://api.zumpo.io/v1/events?profileId=prof_shop&limit=50'],
        [fn () => $c->events()->get('evt_1', ['profileId' => 'prof_shop']), 'GET', 'https://api.zumpo.io/v1/events/evt_1?profileId=prof_shop'],
        [fn () => $c->events()->restate('evt_1', ['value' => 99.0]), 'PATCH', 'https://api.zumpo.io/v1/events/evt_1'],
        [fn () => $c->events()->retract('evt_1', ['profileId' => 'prof_shop']), 'DELETE', 'https://api.zumpo.io/v1/events/evt_1?profileId=prof_shop'],
        [fn () => $c->events()->overview(['profileId' => 'prof_shop']), 'GET', 'https://api.zumpo.io/v1/events/overview?profileId=prof_shop'],
        [fn () => $c->events()->accuracy(['profileId' => 'prof_shop']), 'GET', 'https://api.zumpo.io/v1/events/accuracy?profileId=prof_shop'],
        [fn () => $c->events()->listDestinations(['profileId' => 'prof_shop']), 'GET', 'https://api.zumpo.io/v1/events/destinations?profileId=prof_shop'],
        [fn () => $c->events()->createDestination(['profileId' => 'prof_shop', 'platform' => 'meta']), 'POST', 'https://api.zumpo.io/v1/events/destinations'],
        [fn () => $c->events()->deleteDestination('dest_1'), 'DELETE', 'https://api.zumpo.io/v1/events/destinations/dest_1'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Ads resource maps to exact verified /v1/ads OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->ads()->list(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/ads?accountId=acc_1'],
        [fn () => $c->ads()->get('ad_1'), 'GET', 'https://api.zumpo.io/v1/ads/ad_1'],
        [fn () => $c->ads()->create(['name' => 'Spring Sale']), 'POST', 'https://api.zumpo.io/v1/ads/create'],
        [fn () => $c->ads()->boost(['postId' => 'post_1']), 'POST', 'https://api.zumpo.io/v1/ads/boost'],
        [fn () => $c->ads()->update('ad_1', ['name' => 'Updated']), 'PUT', 'https://api.zumpo.io/v1/ads/ad_1'],
        [fn () => $c->ads()->updateStatus('ad_1', ['status' => 'PAUSED']), 'PUT', 'https://api.zumpo.io/v1/ads/ad_1/status'],
        [fn () => $c->ads()->delete('ad_1', ['platform' => 'meta']), 'DELETE', 'https://api.zumpo.io/v1/ads/ad_1?platform=meta'],
        [fn () => $c->ads()->analytics('ad_1', ['fromDate' => '2026-07-01']), 'GET', 'https://api.zumpo.io/v1/ads/ad_1/analytics?fromDate=2026-07-01'],
        [fn () => $c->ads()->listAccounts(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/ads/accounts?accountId=acc_1'],
        [fn () => $c->ads()->listCampaigns(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/ads/campaigns?accountId=acc_1'],
        [fn () => $c->ads()->createCampaign(['name' => 'Q3']), 'POST', 'https://api.zumpo.io/v1/ads/campaigns'],
        [fn () => $c->ads()->getCampaign('cmp_1', ['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/ads/campaigns/cmp_1?accountId=acc_1'],
        [fn () => $c->ads()->updateCampaign('cmp_1', ['name' => 'Q3 v2']), 'PUT', 'https://api.zumpo.io/v1/ads/campaigns/cmp_1'],
        [fn () => $c->ads()->deleteCampaign('cmp_1'), 'DELETE', 'https://api.zumpo.io/v1/ads/campaigns/cmp_1'],
        [fn () => $c->ads()->listLeads(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/ads/leads?accountId=acc_1'],
        [fn () => $c->ads()->sendConversions(['events' => []]), 'POST', 'https://api.zumpo.io/v1/ads/conversions'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Inbox resource maps to exact verified /v1/inbox OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->inbox()->listConversations(['status' => 'open']), 'GET', 'https://api.zumpo.io/v1/inbox/conversations?status=open'],
        [fn () => $c->inbox()->getConversation('conv_1', ['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/inbox/conversations/conv_1?accountId=acc_1'],
        [fn () => $c->inbox()->updateConversation('conv_1', ['status' => 'archived']), 'PUT', 'https://api.zumpo.io/v1/inbox/conversations/conv_1'],
        [fn () => $c->inbox()->deleteConversation('conv_1', ['accountId' => 'acc_1']), 'DELETE', 'https://api.zumpo.io/v1/inbox/conversations/conv_1?accountId=acc_1'],
        [fn () => $c->inbox()->listMessages('conv_1', ['limit' => 25]), 'GET', 'https://api.zumpo.io/v1/inbox/conversations/conv_1/messages?limit=25'],
        [fn () => $c->inbox()->sendMessage('conv_1', ['text' => 'Thanks!']), 'POST', 'https://api.zumpo.io/v1/inbox/conversations/conv_1/messages'],
        [fn () => $c->inbox()->markConversationRead('conv_1'), 'POST', 'https://api.zumpo.io/v1/inbox/conversations/conv_1/read'],
        [fn () => $c->inbox()->unreadCount(['profileId' => 'prof_1']), 'GET', 'https://api.zumpo.io/v1/inbox/unread-count?profileId=prof_1'],
        [fn () => $c->inbox()->listComments(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/inbox/comments?accountId=acc_1'],
        [fn () => $c->inbox()->getPostComments('post_1', ['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/inbox/comments/post_1?accountId=acc_1'],
        [fn () => $c->inbox()->replyToPost('post_1', ['text' => 'Appreciate it!']), 'POST', 'https://api.zumpo.io/v1/inbox/comments/post_1'],
        [fn () => $c->inbox()->listReviews(['minRating' => 4]), 'GET', 'https://api.zumpo.io/v1/inbox/reviews?minRating=4'],
        [fn () => $c->inbox()->replyToReview('rev_1', ['text' => 'Thank you!']), 'POST', 'https://api.zumpo.io/v1/inbox/reviews/rev_1/reply'],
        [fn () => $c->inbox()->listMentions(['accountId' => 'acc_1']), 'GET', 'https://api.zumpo.io/v1/inbox/mentions?accountId=acc_1'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Media resource maps to exact verified /v1/media OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->media()->prepare(['filename' => 'reel.mp4', 'mimeType' => 'video/mp4']), 'POST', 'https://api.zumpo.io/v1/media/prepare'],
        [fn () => $c->media()->presign(['filename' => 'photo.jpg', 'contentType' => 'image/jpeg']), 'POST', 'https://api.zumpo.io/v1/media/presign'],
        [fn () => $c->media()->complete('med_1'), 'POST', 'https://api.zumpo.io/v1/media/med_1/complete'],
        [fn () => $c->media()->delete('med_1'), 'DELETE', 'https://api.zumpo.io/v1/media/med_1'],
        [fn () => $c->media()->createUploadLink(['expiresInSeconds' => 3600]), 'POST', 'https://api.zumpo.io/v1/media/upload-links'],
        [fn () => $c->media()->getUploadLink('lnk_1'), 'GET', 'https://api.zumpo.io/v1/media/upload-links/lnk_1'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('WebhookEndpoints resource maps to exact verified /v1/webhooks OpenAPI routes', static function (): void {
    $t = new MockTransport();
    $c = new ZumpoClient('sk_live_test', transport: $t);

    $cases = [
        [fn () => $c->webhooks()->list(['limit' => 20]), 'GET', 'https://api.zumpo.io/v1/webhooks?limit=20'],
        [fn () => $c->webhooks()->create(['url' => 'https://example.com/zumpo-hook', 'events' => ['post.published']]), 'POST', 'https://api.zumpo.io/v1/webhooks'],
        [fn () => $c->webhooks()->get('wh_1'), 'GET', 'https://api.zumpo.io/v1/webhooks/wh_1'],
        [fn () => $c->webhooks()->delete('wh_1'), 'DELETE', 'https://api.zumpo.io/v1/webhooks/wh_1'],
        [fn () => $c->webhooks()->deliveries('wh_1', ['limit' => 10]), 'GET', 'https://api.zumpo.io/v1/webhooks/wh_1/logs?limit=10'],
        [fn () => $c->webhooks()->sendTest('wh_1'), 'POST', 'https://api.zumpo.io/v1/webhooks/wh_1/test'],
        [fn () => $c->webhooks()->credentials('wh_1'), 'GET', 'https://api.zumpo.io/v1/webhooks/wh_1/credentials'],
        [fn () => $c->webhooks()->getSettings(), 'GET', 'https://api.zumpo.io/v1/webhooks/settings'],
        [fn () => $c->webhooks()->updateSettings(['enabled' => true]), 'PUT', 'https://api.zumpo.io/v1/webhooks/settings'],
        [fn () => $c->webhooks()->redeliver(['deliveryId' => 'del_1']), 'POST', 'https://api.zumpo.io/v1/webhooks/logs/redeliver'],
    ];

    foreach ($cases as [$call, $method, $url]) {
        $t->pushJson(200, ['ok' => true]);
        $call();
        $req = $t->lastRequest();
        assertSameValue($method, $req['method']);
        assertSameValue($url, $req['url']);
    }
});

test('Laravel config/zumpo.php loads cleanly in plain PHP with sane defaults', static function (): void {
    $config = require __DIR__ . '/../config/zumpo.php';
    assertTrue(is_array($config));
    assertSameValue('https://api.zumpo.io', $config['base_url']);
    assertSameValue(30000, $config['timeout_ms']);
    assertSameValue(2, $config['max_retries']);
    assertSameValue(300, $config['webhook_tolerance']);
});

echo "\nSummary: {$passed} passed, {$failed} failed.\n";

if ($failed > 0) {
    exit(1);
}
