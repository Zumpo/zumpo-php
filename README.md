# Zumpo PHP & Laravel SDK (`zumpo/zumpo-php`)

Official, zero-dependency PHP 8.2+ & Laravel SDK for the [Zumpo](https://zumpo.io) unified social media publishing, ads, inbox, media, webhooks, and server-side Conversions API (CAPI).

- **Zero vendor dependencies** — requires only PHP 8.2+ with standard `ext-curl`, `ext-json`, and `ext-hash`, so it installs cleanly without dependency conflicts in **Laravel**, **WordPress**, **WooCommerce**, **Symfony**, and plain PHP projects.
- **Production-grade HTTP reliability** — automatic UUID v4 `Idempotency-Key` generation on mutating requests (reused across retries), automatic `Retry-After` & exponential backoff on `429`, `503`, `504` (and transient `5xx`/connection failures), fail-closed 10 MiB response memory limit, and pluggable `HttpTransportInterface`.
- **Exact HMAC-SHA256 webhook verification** — constant-time `hash_equals` verification matching Zumpo's wire format (`x-zumpo-signature`, `x-zumpo-timestamp`, `<timestamp>.<rawBody>`, bidirectional ±300s replay window, and multi-secret rotation).
- **Optional zero-coupling Laravel integration** — auto-discovered `ZumpoServiceProvider`, `Zumpo` Facade, and publishable `config/zumpo.php`.

Documentation: **[https://docs.zumpo.io](https://docs.zumpo.io)** · Product & Dashboard: **[https://zumpo.io](https://zumpo.io)**

---

## Installation

### Via Composer (GitHub VCS repository — available today)

Add the repository to your project's `composer.json`:

```json
{
  "repositories": [
    {
      "type": "vcs",
      "url": "https://github.com/Zumpo/zumpo-php"
    }
  ],
  "require": {
    "zumpo/zumpo-php": "dev-main"
  }
}
```

Then install:

```bash
composer update zumpo/zumpo-php
```

### Via Packagist (upcoming)

Once published on Packagist, install directly with:

```bash
composer require zumpo/zumpo-php
```

---

## Quickstart (Plain PHP)

```php
<?php

declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Zumpo\ZumpoClient;

$zumpo = new ZumpoClient(apiKey: getenv('ZUMPO_API_KEY') ?: 'sk_...');

// List connected social accounts
$accounts = $zumpo->accounts()->list(['limit' => 20]);

// Publish or schedule a cross-platform post
$post = $zumpo->posts()->create([
    'content' => 'Shipping our new release today!',
    'publishNow' => true,
    'platforms' => [
        ['platform' => 'instagram', 'accountId' => 'acc_...'],
        ['platform' => 'linkedin', 'accountId' => 'acc_...'],
    ],
]);
```

---

## Laravel Integration

Laravel automatically discovers `Zumpo\Laravel\ZumpoServiceProvider` and the `Zumpo` Facade.

1. Publish the configuration file (optional):

```bash
php artisan vendor:publish --tag=zumpo-config
```

2. Add your API key and webhook signing secret to `.env`:

```dotenv
ZUMPO_API_KEY=sk_...
ZUMPO_WEBHOOK_SECRET=whsec_...
```

3. Use the `Zumpo` Facade or inject `Zumpo\ZumpoClient`:

```php
<?php

use Zumpo\Laravel\ZumpoFacade as Zumpo;

$post = Zumpo::posts()->create([
    'content' => 'Published straight from Laravel.',
    'scheduledFor' => '2026-08-01T14:00:00Z',
    'platforms' => [
        ['platform' => 'linkedin', 'accountId' => 'acc_...'],
    ],
]);
```

---

## Server-Side Conversions API (CAPI) — WooCommerce & Laravel

Send server-side `Purchase`, `AddToCart`, or `Lead` events to `POST /v1/events` so Zumpo fans them out to Meta CAPI, TikTok Events API, Google Ads, Pinterest, LinkedIn, and Snapchat. Pass raw `email` and `phone` — Zumpo normalizes and hashes identifiers per platform automatically.

### WooCommerce (`woocommerce_payment_complete`)

```php
<?php

use Zumpo\ZumpoClient;

add_action('woocommerce_payment_complete', static function (int $orderId): void {
    $order = wc_get_order($orderId);
    if (!$order) {
        return;
    }

    $zumpo = new ZumpoClient(apiKey: ZUMPO_API_KEY);

    $zumpo->events()->track(
        profileId: ZUMPO_PROFILE_ID,
        eventName: 'Purchase',
        event: [
            'orderId' => (string) $order->get_id(),
            'eventTime' => $order->get_date_created()?->getTimestamp() ?? time(),
            'value' => (float) $order->get_total(),
            'currency' => $order->get_currency(),
            'actionSource' => 'website',
            'sourceUrl' => $order->get_checkout_order_received_url(),
            'user' => [
                'email' => $order->get_billing_email(),
                'phone' => $order->get_billing_phone(),
                'firstName' => $order->get_billing_first_name(),
                'lastName' => $order->get_billing_last_name(),
                'ipAddress' => $order->get_customer_ip_address(),
                'userAgent' => $order->get_customer_user_agent(),
                'country' => $order->get_billing_country(),
                'zip' => $order->get_billing_postcode(),
                'clickIds' => array_filter([
                    'fbp' => $_COOKIE['_fbp'] ?? null,
                    'fbc' => $_COOKIE['_fbc'] ?? null,
                    'ttp' => $_COOKIE['_ttp'] ?? null,
                ]),
            ],
        ],
        options: [
            'idempotencyKey' => 'wc-order-' . $order->get_id(),
        ],
    );
});
```

### Raw Batch Events (`POST /v1/events`)

```php
<?php

$response = $zumpo->events()->send([
    'profileId' => 'prof_...',
    'events' => [
        [
            'eventName' => 'Lead',
            'eventId' => 'lead_98765',
            'eventTime' => time(),
            'user' => [
                'email' => 'customer@example.com',
                'ipAddress' => '203.0.113.42',
            ],
        ],
    ],
]);
```

---

## Webhook Signature Verification

Zumpo signs every webhook delivery with HMAC-SHA256 over `<timestamp>.<rawBody>` using your verbatim UTF-8 signing secret:

- `x-zumpo-signature` — 64-character lowercase hex digest (no prefix)
- `x-zumpo-timestamp` — integer Unix timestamp in seconds
- Replay protection — bidirectional ±300 seconds by default

> **Important:** Always pass the exact raw HTTP request body bytes — never `json_encode($request->all())`.

### Plain PHP Webhook Handler

```php
<?php

use Zumpo\Exceptions\ZumpoSignatureException;
use Zumpo\Webhooks\WebhookSignature;

$rawBody = file_get_contents('php://input') ?: '';
$headers = function_exists('getallheaders') ? getallheaders() : [];

try {
    $event = WebhookSignature::constructEvent(
        rawBody: $rawBody,
        headers: $headers,
        secret: getenv('ZUMPO_WEBHOOK_SECRET') ?: '',
    );
} catch (ZumpoSignatureException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
    exit;
}

// Handle $event['type'] (e.g. 'post.published', 'inbox.message.received')
http_response_code(200);
```

### Laravel Webhook Controller (with Zero-Downtime Secret Rotation)

```php
<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Zumpo\Exceptions\ZumpoSignatureException;
use Zumpo\Webhooks\WebhookSignature;

final class ZumpoWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            $event = WebhookSignature::constructEvent(
                rawBody: $request->getContent(),
                headers: $request->headers->all(),
                secret: array_filter([
                    config('zumpo.webhook_secret'),
                    env('ZUMPO_WEBHOOK_SECRET_PREVIOUS'),
                ]),
                toleranceSeconds: (int) config('zumpo.webhook_tolerance', 300),
            );
        } catch (ZumpoSignatureException) {
            return response('Invalid webhook signature.', 400);
        }

        // Process $event['type'] asynchronously via a queued job...

        return response('ok', 200);
    }
}
```

---

## Resources & Escape Hatch

| Accessor | Prefix | Highlights |
| --- | --- | --- |
| `$zumpo->posts()` | `/v1/posts` | `list`, `create`, `createBulk`, `get`, `update`, `delete`, `retry`, `unpublish`, `approve`, `reject`, `recycle`, `cancelPending` |
| `$zumpo->accounts()` | `/v1/accounts` | `list`, `get`, `update`, `moveToProfile`, `delete`, `disconnect`, `health`, `allHealth`, `capabilities`, `followerStats`, `dailyPostUsage` |
| `$zumpo->profiles()` | `/v1/profiles` | `list`, `create`, `get`, `update`, `delete`, `limits`, `pause`, `resume` |
| `$zumpo->events()` | `/v1/events` | `send`, `track`, `list`, `get`, `restate`, `retract`, `overview`, `accuracy`, `listDestinations`, `createDestination`, `deleteDestination` |
| `$zumpo->ads()` | `/v1/ads` | `list`, `get`, `create`, `boost`, `update`, `updateStatus`, `delete`, `analytics`, `listAccounts`, `listCampaigns`, `createCampaign`, `getCampaign`, `updateCampaign`, `deleteCampaign`, `listLeads`, `sendConversions` |
| `$zumpo->inbox()` | `/v1/inbox` | `listConversations`, `getConversation`, `updateConversation`, `deleteConversation`, `listMessages`, `sendMessage`, `markConversationRead`, `unreadCount`, `listComments`, `getPostComments`, `replyToPost`, `listReviews`, `replyToReview`, `listMentions` |
| `$zumpo->media()` | `/v1/media` | `prepare`, `presign`, `complete`, `delete`, `createUploadLink`, `getUploadLink` |
| `$zumpo->webhooks()` | `/v1/webhooks` | `list`, `create`, `get`, `delete`, `deliveries`, `sendTest`, `credentials`, `getSettings`, `updateSettings`, `redeliver` |

Call any additional Zumpo endpoint directly via `$zumpo->request()`:

```php
$health = $zumpo->request('GET', '/v1/health');
```

---

## Error Handling

All SDK exceptions inherit from `Zumpo\Exceptions\ZumpoException`:

- `Zumpo\Exceptions\ZumpoApiException` — non-2xx API response with `$status`, `$type`, `$errorCode`, `$param`, `$requestId`, `$docUrl`, `$details`, `$platform`, `$platformError`, and `$retryAfterMs`.
- `Zumpo\Exceptions\ZumpoConnectionException` — network, DNS, TLS, timeout, or oversized response failure.
- `Zumpo\Exceptions\ZumpoSignatureException` — invalid or replayed webhook delivery.

---

## Pricing Note

Your first **2 connected accounts are free permanently** on Zumpo. Live X (Twitter) publishing is billed separately. See [https://zumpo.io](https://zumpo.io) and [https://docs.zumpo.io](https://docs.zumpo.io) for current plan details.

---

## Running Tests Locally

No `composer install` required:

```bash
find src config tests -name '*.php' -print0 | xargs -0 -n1 php -l
php tests/run.php
```

## License

MIT — see [LICENSE](LICENSE).
