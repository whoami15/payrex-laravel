<?php

declare(strict_types=1);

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
    | timeout         - Seconds to wait for a response. 0 waits without limit.
    | connect_timeout - Seconds to wait for a connection. 0 waits without limit.
    | retries         - Times to send a GET request again after a connection
    |                   failure, a timeout (408), a rate limit (429) or a server
    |                   error (5xx). Requests that create or change something
    |                   are never sent again, because PayRex has no idempotency
    |                   keys.
    | retry_delay     - Milliseconds to wait before each retry.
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
    | enabled     - Register the package's webhook route. Null registers it
    |               once a webhook secret is set. Set it to false when you
    |               define a webhook route of your own.
    | secret      - The secret key of your webhook endpoint (whsk_...), used to
    |               verify signatures. While you replace a secret, accept both
    |               by separating them with a comma or using an array here.
    | path        - The path PayRex sends events to.
    | middleware  - Middleware that runs before the signature check, such as
    |               ['throttle:120,1'].
    | tolerance   - Seconds a signature may be old. 0 turns the check off.
    |               Payrex::constructEvent() uses it too.
    | deduplicate - Skip events that were already handled. PayRex sends an
    |               event again when it does not get a 2xx response in time.
    | cache_store - The cache store that remembers handled events. Null uses
    |               your default store. Use one that several servers share and
    |               that `php artisan cache:clear` does not empty.
    |
    | The route is outside the "web" middleware group, so it needs no CSRF
    | exception. Register a route of your own outside that group too, with
    | "then" in the withRouting() call of bootstrap/app.php.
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
    ],

];
