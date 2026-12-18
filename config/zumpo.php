<?php

declare(strict_types=1);

$readEnv = static function (string $key, mixed $default): mixed {
    if (function_exists('env')) {
        return env($key, $default);
    }

    $value = getenv($key);

    return $value === false ? $default : $value;
};

return [
    /*
    |--------------------------------------------------------------------------
    | Zumpo API Key
    |--------------------------------------------------------------------------
    |
    | Your live Zumpo API key (prefixed with `sk_`). Create and manage keys in
    | your Zumpo dashboard at https://zumpo.io.
    |
    */
    'api_key' => (string) $readEnv('ZUMPO_API_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | API Base URL
    |--------------------------------------------------------------------------
    |
    | Defaults to the production Zumpo API. Trailing `/v1` or `/` is normalized
    | automatically by ZumpoClient.
    |
    */
    'base_url' => (string) $readEnv('ZUMPO_BASE_URL', 'https://api.zumpo.io'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Timeout (Milliseconds)
    |--------------------------------------------------------------------------
    |
    | Per-attempt request timeout in milliseconds (1000 to 600000).
    |
    */
    'timeout_ms' => (int) $readEnv('ZUMPO_TIMEOUT_MS', 30000),

    /*
    |--------------------------------------------------------------------------
    | Automatic Retries
    |--------------------------------------------------------------------------
    |
    | Maximum retry attempts on transient 429/5xx responses and connection
    | failures (0 to 10). Mutating requests reuse a single Idempotency-Key
    | across retries.
    |
    */
    'max_retries' => (int) $readEnv('ZUMPO_MAX_RETRIES', 2),

    /*
    |--------------------------------------------------------------------------
    | Webhook Signing Secret & Tolerance
    |--------------------------------------------------------------------------
    |
    | Used with Zumpo\Webhooks\WebhookSignature::constructEvent() to verify
    | incoming `x-zumpo-signature` and `x-zumpo-timestamp` headers.
    |
    */
    'webhook_secret' => (string) $readEnv('ZUMPO_WEBHOOK_SECRET', ''),
    'webhook_tolerance' => (int) $readEnv('ZUMPO_WEBHOOK_TOLERANCE', 300),
];
