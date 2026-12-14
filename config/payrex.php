<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;

return [

    /*
    |--------------------------------------------------------------------------
    | API Keys
    |--------------------------------------------------------------------------
    |
    | Your PayRex API keys, from Dashboard > Developers > API Keys. The secret
    | key authenticates requests from your server and must never reach the
    | browser. The public key is for PayRex.js and is safe to expose.
    |
    | The key decides the mode: test keys (sk_test_..., pk_test_...) work in
    | test mode, live keys (sk_live_..., pk_live_...) move real money.
    |
    */

    'secret_key' => env('PAYREX_SECRET_KEY', ''),

    'public_key' => env('PAYREX_PUBLIC_KEY', ''),

    /*
    |--------------------------------------------------------------------------
    | Default Currency
    |--------------------------------------------------------------------------
    |
    | Sent when you create a payment intent, checkout session, refund,
    | customer or billing statement without a currency. PayRex currently
    | supports PHP (Philippine peso) only.
    |
    */

    'currency' => env('PAYREX_CURRENCY', 'PHP'),

    /*
    |--------------------------------------------------------------------------
    | HTTP Client
    |--------------------------------------------------------------------------
    |
    | api_base_url    - The PayRex API base URL.
    | timeout         - Seconds to wait for a response.
    | connect_timeout - Seconds to wait for a connection.
    | retries         - Times a failed GET request (408 timeout, 429 rate limit,
    |                   5xx server error, or connection failure) is retried after
    |                   the first attempt. 0 disables retries. Requests that
    |                   create or change data are never retried, because PayRex
    |                   does not support idempotency keys.
    | retry_delay     - Base delay in milliseconds for exponential backoff with
    |                   jitter (capped at 30 seconds; 429/503 Retry-After headers
    |                   take precedence when present).
    |
    */

    'api_base_url' => env('PAYREX_API_BASE_URL', 'https://api.payrexhq.com'),

    'timeout' => env('PAYREX_TIMEOUT', 30),

    'connect_timeout' => env('PAYREX_CONNECT_TIMEOUT', 30),

    'retries' => env('PAYREX_RETRIES', 0),

    'retry_delay' => env('PAYREX_RETRY_DELAY', 100),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | enabled           - Register the built-in webhook route (POST {path}).
    |                     Leave null to auto-enable once any webhook secret is
    |                     configured (string or array); set
    |                     PAYREX_WEBHOOK_ENABLED=false when you define your own
    |                     webhook route.
    | secret            - The webhook endpoint's secret key (whsk_...), used to
    |                     verify signatures. Accepts a comma-separated list (or
    |                     an array in config) to support zero-downtime rotation.
    | path              - The URI path PayRex sends events to.
    | middleware        - Extra middleware for the built-in route (for example
    |                     'throttle:120,1'), run before the signature check.
    | tolerance         - Maximum age/skew of a signature in seconds (0 disables
    |                     the check). Also used by Payrex::constructEvent().
    | deduplicate       - Skip events that were already handled. PayRex
    |                     redelivers an event when it does not get a 2xx
    |                     response in time.
    | cache_store       - Cache store for webhook deduplication (null uses your
    |                     app's default cache store). Use a dedicated,
    |                     non-evicting store in production so `cache:clear`
    |                     does not erase handled event IDs.
    | deduplication_ttl - Seconds to remember a handled event ID (default 4 days).
    | processing_ttl    - Seconds an in-flight event ID stays locked (default 5 min).
    | queue             - Set to true (default queue) or a queue name (e.g.
    |                     'webhooks') to process webhooks asynchronously on a
    |                     queue and respond 200 to PayRex immediately. Leave
    |                     null to dispatch listeners synchronously.
    | queue_connection  - Queue connection for async webhook processing (null
    |                     uses the default queue connection).
    | job               - Job class dispatched when async webhook processing is
    |                     enabled. Extend ProcessWebhook to customize retries,
    |                     backoff, or middleware.
    |
    | The built-in route is registered outside the "web" middleware group, so
    | it needs no CSRF exception. Only a route you define yourself inside the
    | "web" group does.
    |
    */

    'webhook' => [
        'enabled' => env('PAYREX_WEBHOOK_ENABLED'),
        'secret' => env('PAYREX_WEBHOOK_SECRET', ''),
        'path' => env('PAYREX_WEBHOOK_PATH', 'payrex/webhook'),
        'middleware' => [],
        'tolerance' => env('PAYREX_WEBHOOK_TOLERANCE', 300),
        'deduplicate' => env('PAYREX_WEBHOOK_DEDUPLICATE', true),
        'cache_store' => env('PAYREX_WEBHOOK_CACHE_STORE'),
        'deduplication_ttl' => env('PAYREX_WEBHOOK_DEDUPLICATION_TTL', 4 * 24 * 60 * 60),
        'processing_ttl' => env('PAYREX_WEBHOOK_PROCESSING_TTL', 5 * 60),
        'queue' => env('PAYREX_WEBHOOK_QUEUE'),
        'queue_connection' => env('PAYREX_WEBHOOK_QUEUE_CONNECTION'),
        'job' => ProcessWebhook::class,
    ],

];
