<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\ApiError;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\RawResponse;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Exceptions\AuthenticationException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\RateLimitException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;

it('constructs a typed event from a valid webhook payload', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    $payload = json_encode([
        'id' => 'evt_123',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_123', 'resource' => 'payment_intent', 'amount' => 50000],
    ]);

    $header = buildWebhookSignature($payload, 'whsk_test');
    $event = $client->constructEvent($payload, $header, 'whsk_test');

    /** @var PaymentIntent $data */
    $data = $event->data();

    expect($event)
        ->toBeInstanceOf(PaymentIntentSucceeded::class)
        ->and($event->eventType())->toBe(WebhookEventType::PaymentIntentSucceeded)
        ->and($data)->toBeInstanceOf(PaymentIntent::class)
        ->and($data->id)->toBe('pi_123')
        ->and($data['amount'])->toBe(50000)
        ->and($event->isLiveMode())->toBeFalse();
});

it('falls back to WebhookReceived for unknown event types', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    $payload = json_encode([
        'id' => 'evt_456',
        'type' => 'unknown.event',
        'livemode' => false,
        'data' => ['id' => 'res_456', 'resource' => 'test'],
    ]);

    $header = buildWebhookSignature($payload, 'whsk_test');
    $event = $client->constructEvent($payload, $header, 'whsk_test');

    expect($event)
        ->toBeInstanceOf(WebhookReceived::class)
        ->and($event->eventType())->toBeNull();
});

it('throws on invalid signature in constructEvent', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    $payload = json_encode(['type' => 'payment_intent.succeeded']);
    $timestamp = time();
    $header = "t={$timestamp},te=invalid,li=";

    $client->constructEvent($payload, $header, 'whsk_test');
})->throws(WebhookVerificationException::class);

it('throws on invalid JSON payload in constructEvent', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    $payload = 'not-json';
    $header = buildWebhookSignature($payload, 'whsk_test');

    $client->constructEvent($payload, $header, 'whsk_test');
})->throws(WebhookVerificationException::class, 'Invalid JSON payload.');

it('respects custom tolerance in constructEvent', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    $payload = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_123', 'resource' => 'payment_intent']]);
    $oldTimestamp = time() - 600;
    $header = buildWebhookSignature($payload, 'whsk_test', $oldTimestamp);

    $client->constructEvent($payload, $header, 'whsk_test', tolerance: 0);
})->throwsNoExceptions();

it('uses the configured tolerance when tolerance is null', function () {
    $client = PayrexClient::make(
        secretKey: 'sk_test_123',
        baseUrl: 'https://api.payrexhq.com',
        webhookSecret: 'whsk_test',
        webhookTolerance: 1000,
    );

    $payload = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_123', 'resource' => 'payment_intent']]);
    $header = buildWebhookSignature($payload, 'whsk_test', time() - 600);

    $client->constructEvent($payload, $header);
})->throwsNoExceptions();

it('rejects an old signature with the default tolerance', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com', webhookSecret: 'whsk_test');

    $payload = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_123', 'resource' => 'payment_intent']]);
    $header = buildWebhookSignature($payload, 'whsk_test', time() - 600);

    $client->constructEvent($payload, $header);
})->throws(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');

it('reads the webhook tolerance from config', function () {
    config(['payrex.webhook.tolerance' => 1000]);
    app()->forgetInstance(PayrexClient::class);

    $payload = json_encode(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_123', 'resource' => 'payment_intent']]);
    $header = buildWebhookSignature($payload, config('payrex.webhook.secret'), time() - 600);

    app(PayrexClient::class)->constructEvent($payload, $header);
})->throwsNoExceptions();

it('uses configured webhook secret when secret is null', function () {
    $client = PayrexClient::make(
        secretKey: 'sk_test_123',
        baseUrl: 'https://api.payrexhq.com',
        webhookSecret: 'whsk_configured',
    );

    $payload = json_encode([
        'id' => 'evt_123',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_123', 'resource' => 'payment_intent', 'amount' => 50000],
    ]);

    $header = buildWebhookSignature($payload, 'whsk_configured');
    $event = $client->constructEvent($payload, $header);

    expect($event)->toBeInstanceOf(PaymentIntentSucceeded::class);
});

it('preserves exception details across all exception types', function () {
    $body = loadFixture('errors/validation.json');

    $exceptions = [
        AuthenticationException::fromResponse($body, 401),
        InvalidRequestException::fromResponse($body, 400),
        ResourceNotFoundException::fromResponse($body, 404),
        RateLimitException::fromResponse($body, 429),
        PayrexApiException::fromResponse($body, 422),
    ];

    foreach ($exceptions as $exception) {
        expect(array_map(fn (ApiError $error) => $error->toArray(), $exception->errors))->toBe($body['errors'])
            ->and($exception->body)->toBe($body)
            ->and($exception->statusCode)->toBeGreaterThan(0);
    }
});

it('sends a raw request to an endpoint without a method', function () {
    Http::fake(['https://api.payrexhq.com/payment_links' => Http::response(['id' => 'plink_1', 'resource' => 'payment_link', 'url' => 'https://pay.test/l/1'])]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $response = $client->request('POST', '/payment_links', ['amount' => 10000, 'payment_methods' => [PaymentMethodType::Card]]);

    expect($response)->toBeInstanceOf(RawResponse::class)
        ->and($response['url'])->toBe('https://pay.test/l/1');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/payment_links'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization')
        && $request['amount'] === '10000'
        && str_contains($request->body(), 'payment_methods%5B%5D=card'));
});

it('accepts a raw request path without a leading slash', function () {
    Http::fake(['https://api.payrexhq.com/payment_links/plink_1' => Http::response(['id' => 'plink_1'])]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->request('GET', 'payment_links/plink_1')['id'])->toBe('plink_1');
});

it('returns an empty response for an empty body', function () {
    Http::fake(['https://api.payrexhq.com/things/1/ping' => Http::response('', 200)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->request('POST', '/things/1/ping')->toArray())->toBe([]);
});

it('throws the usual exceptions for a failed raw request', function () {
    Http::fake(['https://api.payrexhq.com/nope' => Http::response(loadFixture('errors/route_not_found.json'), 404)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->request('GET', '/nope'))
        ->toThrow(function (ResourceNotFoundException $exception) {
            expect($exception->firstError()?->code)->toBe(ErrorCode::RouteNotFound);
        });
});

it('verifies webhooks without a secret key configured', function () {
    config(['payrex.secret_key' => '']);
    app()->forgetInstance(Transport::class);
    app()->forgetInstance(PayrexClient::class);

    $payload = json_encode(WebhookPayload::make(WebhookEventType::PaymentIntentSucceeded));

    $event = app(PayrexClient::class)->constructEvent($payload, WebhookPayload::signature($payload, 'whsk_test_secret'));

    expect($event)->toBeInstanceOf(PaymentIntentSucceeded::class);
});

it('refuses an API request without a secret key configured', function () {
    Http::fake();
    config(['payrex.secret_key' => '']);
    app()->forgetInstance(Transport::class);
    app()->forgetInstance(PayrexClient::class);

    expect(fn () => app(PayrexClient::class)->customers()->retrieve('cus_1'))
        ->toThrow(MissingSecretKeyException::class, 'PayRex secret key is empty. Set PAYREX_SECRET_KEY in your .env file.');

    Http::assertNothingSent();
});

it('copies the client with another secret key and keeps its settings', function () {
    Http::fake(['https://payrex.test/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_platform', baseUrl: 'https://payrex.test', currency: 'USD', webhookSecret: 'whsk_platform');
    $tenant = $client->withSecretKey('sk_test_tenant');

    $tenant->paymentIntents()->create(10000);

    expect($tenant)->not->toBe($client)
        ->and($tenant->defaultCurrency())->toBe('USD');

    Http::assertSent(fn ($request) => $request->url() === 'https://payrex.test/payment_intents'
        && $request->header('Authorization') === ['Basic '.base64_encode('sk_test_tenant:')]
        && $request['currency'] === 'USD');
});

it('keeps the timeouts and retries of the client in a copy with another secret key', function () {
    $sent = [];
    Http::fake(function ($request, array $options) use (&$sent) {
        $sent[] = [$options['timeout'], $options['connect_timeout']];

        return Http::response([], 500);
    });

    $tenant = PayrexClient::make(secretKey: 'sk_test_platform', timeout: 12, connectTimeout: 7, retries: 2, retryDelay: 0)->withSecretKey('sk_test_tenant');

    expect(fn () => $tenant->customers()->retrieve('cus_1'))->toThrow(PayrexApiException::class)
        ->and($sent)->toBe([[12, 7], [12, 7], [12, 7]]);
});

it('keeps the public key, webhook secret and webhook tolerance of the client in a copy with another secret key', function () {
    $tenant = PayrexClient::make(secretKey: 'sk_test_platform', webhookSecret: 'whsk_platform', webhookTolerance: 60, publicKey: 'pk_test_platform')->withSecretKey('sk_test_tenant');
    $payload = (string) json_encode(WebhookPayload::make('payment_intent.succeeded'));
    $signedAt = fn (int $secondsAgo): string => WebhookPayload::signature($payload, 'whsk_platform', now()->subSeconds($secondsAgo)->getTimestamp());

    expect($tenant->publicKey())->toBe('pk_test_platform')
        ->and($tenant->constructEvent($payload, $signedAt(50)))->toBeInstanceOf(PaymentIntentSucceeded::class)
        ->and(fn () => $tenant->constructEvent($payload, $signedAt(70)))->toThrow(WebhookVerificationException::class);
});

it('rejects empty, list, or malformed JSON webhook payloads in constructEvent()', function (string $payload) {
    $header = WebhookPayload::signature($payload, 'whsk_test');

    expect(fn () => Payrex::constructEvent($payload, $header, 'whsk_test'))
        ->toThrow(WebhookVerificationException::class);
})->with([
    'empty array' => '[]',
    'non-empty array' => '[1, 2, 3]',
    'empty object' => '{}',
    'string data' => '{"id":"evt_1","type":"payment_intent.succeeded","data":"bad"}',
    'non-string type' => '{"id":"evt_1","type":123,"data":{"id":"pi_1"}}',
]);

it('trims the arguments of make() and takes a blank currency as PHP', function () {
    $client = PayrexClient::make(secretKey: ' sk_test_123 ', baseUrl: ' https://api.payrexhq.com ', currency: '   ', publicKey: ' pk_test_123 ');

    expect($client->isTestMode())->toBeTrue()
        ->and($client->defaultCurrency())->toBe('PHP')
        ->and($client->publicKey())->toBe('pk_test_123');
});

it('reads the mode from the secret key', function (string $secretKey, bool $isLiveMode, bool $isTestMode) {
    $client = new PayrexClient(new HttpTransport($secretKey));

    expect($client->isLiveMode())->toBe($isLiveMode)
        ->and($client->isTestMode())->toBe($isTestMode);
})->with([
    'live key' => ['sk_live_123', true, false],
    'test key' => ['sk_test_123', false, true],
    'another key' => ['custom_key', false, false],
    'no key' => ['', false, false],
]);

it('refuses a timeout below zero', function () {
    PayrexClient::make(secretKey: 'sk_test_123', timeout: -5);
})->throws(InvalidArgumentException::class, 'must be 0 or more');
