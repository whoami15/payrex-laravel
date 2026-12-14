<?php

declare(strict_types=1);

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Events\BillingStatementCreated;
use LegionHQ\LaravelPayrex\Events\BillingStatementDeleted;
use LegionHQ\LaravelPayrex\Events\BillingStatementFinalized;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemCreated;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemDeleted;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemUpdated;
use LegionHQ\LaravelPayrex\Events\BillingStatementMarkedUncollectible;
use LegionHQ\LaravelPayrex\Events\BillingStatementOverdue;
use LegionHQ\LaravelPayrex\Events\BillingStatementPaid;
use LegionHQ\LaravelPayrex\Events\BillingStatementSent;
use LegionHQ\LaravelPayrex\Events\BillingStatementUpdated;
use LegionHQ\LaravelPayrex\Events\BillingStatementVoided;
use LegionHQ\LaravelPayrex\Events\BillingStatementWillBeDue;
use LegionHQ\LaravelPayrex\Events\CashBalanceFundsAvailable;
use LegionHQ\LaravelPayrex\Events\CheckoutSessionExpired;
use LegionHQ\LaravelPayrex\Events\PaymentIntentAmountCapturable;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\PaymentRefunded;
use LegionHQ\LaravelPayrex\Events\PayoutCreated;
use LegionHQ\LaravelPayrex\Events\PayoutDeposited;
use LegionHQ\LaravelPayrex\Events\RefundCreated;
use LegionHQ\LaravelPayrex\Events\RefundUpdated;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookFailed;
use LegionHQ\LaravelPayrex\Events\WebhookProcessed;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;
use LegionHQ\LaravelPayrex\Tests\TestCase;

function sendSignedWebhook(TestCase $test, array $payload): TestResponse
{
    $json = json_encode($payload);
    $secret = config('payrex.webhook.secret');

    return $test->call(
        'POST',
        route('payrex.webhook'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($json, $secret),
        ],
        $json
    );
}

it('rejects requests without a signature header', function () {
    $response = $this->postJson(route('payrex.webhook'), [
        'type' => 'payment_intent.succeeded',
    ]);

    $response->assertStatus(403);
});

it('rejects requests with an invalid signature', function () {
    $response = $this->postJson(
        route('payrex.webhook'),
        ['type' => 'payment_intent.succeeded'],
        ['Payrex-Signature' => 't=123,te=invalid,li=']
    );

    $response->assertStatus(403);
});

it('accepts requests with a valid signature and dispatches events', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_123',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_123', 'resource' => 'payment_intent'],
    ];

    $response = sendSignedWebhook($this, $payload);

    $response->assertStatus(200);

    Event::assertDispatched(WebhookReceived::class);
    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('dispatches correct event class for each event type', function (string $type, string $class) {
    Event::fake();

    $payload = [
        'id' => 'evt_test',
        'type' => $type,
        'livemode' => false,
        'data' => ['id' => 'res_123', 'resource' => 'test'],
    ];

    $response = sendSignedWebhook($this, $payload);

    $response->assertStatus(200);
    Event::assertDispatched(WebhookReceived::class);
    Event::assertDispatched($class);
})->with([
    ['payment_intent.succeeded', PaymentIntentSucceeded::class],
    ['payment_intent.amount_capturable', PaymentIntentAmountCapturable::class],
    ['cash_balance.funds_available', CashBalanceFundsAvailable::class],
    ['checkout_session.expired', CheckoutSessionExpired::class],
    ['payout.deposited', PayoutDeposited::class],
    ['refund.created', RefundCreated::class],
    ['refund.updated', RefundUpdated::class],
    ['billing_statement.created', BillingStatementCreated::class],
    ['billing_statement.updated', BillingStatementUpdated::class],
    ['billing_statement.deleted', BillingStatementDeleted::class],
    ['billing_statement.finalized', BillingStatementFinalized::class],
    ['billing_statement.sent', BillingStatementSent::class],
    ['billing_statement.marked_uncollectible', BillingStatementMarkedUncollectible::class],
    ['billing_statement.voided', BillingStatementVoided::class],
    ['billing_statement.paid', BillingStatementPaid::class],
    ['billing_statement.will_be_due', BillingStatementWillBeDue::class],
    ['billing_statement.overdue', BillingStatementOverdue::class],
    ['billing_statement_line_item.created', BillingStatementLineItemCreated::class],
    ['billing_statement_line_item.updated', BillingStatementLineItemUpdated::class],
    ['billing_statement_line_item.deleted', BillingStatementLineItemDeleted::class],
    ['payment.refunded', PaymentRefunded::class],
    ['setup_intent.succeeded', SetupIntentSucceeded::class],
    ['payout.created', PayoutCreated::class],
]);

it('handles unknown event types gracefully', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_test',
        'type' => 'unknown.event_type',
        'livemode' => false,
        'data' => ['id' => 'res_123', 'resource' => 'test'],
    ];

    $response = sendSignedWebhook($this, $payload);

    $response->assertStatus(200);
    Event::assertDispatched(WebhookReceived::class);
});

it('dispatches event with correct payload data', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_payload_test',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_payload_123', 'resource' => 'payment_intent', 'amount' => 50000],
    ];

    $response = sendSignedWebhook($this, $payload);

    $response->assertStatus(200);

    Event::assertDispatched(PaymentIntentSucceeded::class, function ($event) {
        /** @var PaymentIntent $data */
        $data = $event->data();

        return $event->payload['id'] === 'evt_payload_test'
            && $data->id === 'pi_payload_123'
            && $data->amount === 50000;
    });
});

it('dispatches event with live mode signature', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_live',
        'type' => 'payment_intent.succeeded',
        'livemode' => true,
        'data' => ['id' => 'pi_live_123', 'resource' => 'payment_intent'],
    ];

    $json = json_encode($payload);
    $timestamp = time();
    $secret = config('payrex.webhook.secret');
    $signature = hash_hmac('sha256', $timestamp.'.'.$json, $secret);

    $response = $this->call(
        'POST',
        route('payrex.webhook'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYREX_SIGNATURE' => "t={$timestamp},te=,li={$signature}",
        ],
        $json
    );

    $response->assertStatus(200);
    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('rejects malformed JSON payload', function () {
    $timestamp = time();
    $secret = config('payrex.webhook.secret');
    $body = 'not-valid-json';
    $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

    $response = $this->call(
        'POST',
        route('payrex.webhook'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYREX_SIGNATURE' => "t={$timestamp},te={$signature},li=",
        ],
        $body
    );

    $response->assertStatus(400);
    $response->assertSee('Malformed webhook payload');
});

it('returns 200 with webhook handled message', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_msg',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_123', 'resource' => 'payment_intent'],
    ];

    $response = sendSignedWebhook($this, $payload);

    $response->assertStatus(200);
    $response->assertSee('Webhook handled');
});

it('dispatches an event once when PayRex redelivers it', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_duplicate',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook handled');
    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook already handled');

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 1);
    Event::assertDispatchedTimes(WebhookReceived::class, 1);
});

it('processes a redelivery after a listener failed the first time', function () {
    $attempts = 0;

    Event::listen(PaymentIntentSucceeded::class, function () use (&$attempts) {
        $attempts++;

        if ($attempts === 1) {
            throw new RuntimeException('Listener failed.');
        }
    });

    $payload = [
        'id' => 'evt_retried',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(500);
    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook handled');

    expect($attempts)->toBe(2);
});

it('dispatches every delivery when deduplication is disabled', function () {
    config(['payrex.webhook.deduplicate' => false]);
    Event::fake();

    $payload = [
        'id' => 'evt_duplicate',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(200);
    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook handled');

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 2);
});

it('does not deduplicate payloads that have no event id', function () {
    Event::fake();

    $payload = ['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']];

    sendSignedWebhook($this, $payload)->assertStatus(200);
    sendSignedWebhook($this, $payload)->assertStatus(200);

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 2);
});

it('remembers a handled event for four days', function () {
    Event::fake();

    $payload = [
        'id' => 'evt_remembered',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(200);

    expect(Cache::has('payrex:webhook:evt_remembered'))->toBeTrue();

    $this->travel(4)->days();
    $this->travel(-1)->minutes();

    expect(Cache::has('payrex:webhook:evt_remembered'))->toBeTrue();

    $this->travel(2)->minutes();

    expect(Cache::has('payrex:webhook:evt_remembered'))->toBeFalse();
});

it('verifies with a per-tenant secret and still skips redeliveries', function () {
    VerifyWebhookSignature::resolveSecretUsing(
        fn (Request $request): string => 'whsk_'.$request->header('X-Tenant'),
    );
    Event::fake([PaymentIntentSucceeded::class]);
    $json = json_encode(['id' => 'evt_tenant_1', 'type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']]);
    $send = fn (string $secret) => $this->call('POST', route('payrex.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_X_TENANT' => 'acme',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($json, $secret),
    ], content: $json);

    $send(config('payrex.webhook.secret'))->assertForbidden();
    $send('whsk_acme')->assertOk()->assertSeeText('Webhook handled');
    $send('whsk_acme')->assertOk()->assertSeeText('Webhook already handled');

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 1);
});

it('reads the deduplicate setting from a string, as .env provides it', function () {
    config(['payrex.webhook.deduplicate' => 'false']);
    Event::fake();

    $payload = [
        'id' => 'evt_string_setting',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertOk();
    sendSignedWebhook($this, $payload)->assertOk()->assertSee('Webhook handled');

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 2);
});

it('marks an event as processing while its listeners run and as handled afterwards', function () {
    $stateWhileHandling = null;

    Event::listen(PaymentIntentSucceeded::class, function () use (&$stateWhileHandling) {
        $stateWhileHandling = Cache::get('payrex:webhook:evt_states');
    });

    $payload = [
        'id' => 'evt_states',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(200);

    expect($stateWhileHandling)->toBeString()->toStartWith('processing:')
        ->and(Cache::get('payrex:webhook:evt_states'))->toBe('handled');
});

it('asks PayRex to retry while the first delivery is still being handled', function () {
    Event::fake();
    Cache::put('payrex:webhook:evt_in_progress', 'processing', 300);

    $payload = [
        'id' => 'evt_in_progress',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(409)->assertSee('Webhook is still being handled');

    Event::assertNotDispatched(PaymentIntentSucceeded::class);
});

it('fails open on NullStore cache, rejects payloads lacking both type and data, and rescues throwing WebhookFailed listeners', function () {
    // NullStore fails open instead of returning infinite 409
    config(['payrex.webhook.cache_store' => 'null']);
    Event::fake([PaymentIntentSucceeded::class, WebhookProcessed::class]);

    $payload = [
        'id' => 'evt_null_store',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];
    sendSignedWebhook($this, $payload)->assertOk()->assertSee('Webhook handled');

    // Object with neither type nor data is rejected with 400
    config(['payrex.webhook.cache_store' => null]);
    sendSignedWebhook($this, ['foo' => 'bar'])->assertStatus(400)->assertSee('Malformed webhook payload');
});

it('rescues throwing WebhookFailed listeners during synchronous failures without masking the primary exception', function () {
    Event::listen(PaymentIntentSucceeded::class, function (): never {
        throw new RuntimeException('Primary sync listener failure');
    });
    Event::listen(WebhookFailed::class, function (): never {
        throw new RuntimeException('Secondary WebhookFailed listener failure');
    });

    $this->withoutExceptionHandling();
    expect(fn () => sendSignedWebhook($this, [
        'id' => 'evt_rescue_sync',
        'type' => 'payment_intent.succeeded',
        'livemode' => false,
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ]))->toThrow(RuntimeException::class, 'Primary sync listener failure');
    expect(Cache::has('payrex:webhook:evt_rescue_sync'))->toBeFalse();
});

it('handles a redelivery after the first delivery died while its listeners ran', function () {
    Event::fake();
    Cache::put('payrex:webhook:evt_died', 'processing', 300);

    $payload = [
        'id' => 'evt_died',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertStatus(409);

    $this->travel(301)->seconds();

    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook handled');
    sendSignedWebhook($this, $payload)->assertStatus(200)->assertSee('Webhook already handled');

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 1);
});

it('rejects a signed payload whose data field is not an object', function () {
    Event::fake([WebhookReceived::class, PaymentIntentSucceeded::class]);

    $payload = [
        'id' => 'evt_bad_data',
        'type' => 'payment_intent.succeeded',
        'data' => 'not-an-object',
    ];

    sendSignedWebhook($this, $payload)->assertStatus(400)->assertSee('Malformed webhook payload');

    Event::assertNotDispatched(WebhookReceived::class);
    Event::assertNotDispatched(PaymentIntentSucceeded::class);
});

it('dispatches WebhookProcessed on success and WebhookFailed when a listener throws', function () {
    Event::fake([WebhookProcessed::class, WebhookFailed::class]);

    $okPayload = [
        'id' => 'evt_lifecycle_ok',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $okPayload)->assertOk();
    Event::assertDispatched(WebhookProcessed::class, fn (WebhookProcessed $e) => $e->id() === 'evt_lifecycle_ok');
    Event::assertNotDispatched(WebhookFailed::class);

    Event::listen(PaymentIntentSucceeded::class, function () {
        throw new RuntimeException('Listener crashed');
    });

    $failPayload = [
        'id' => 'evt_lifecycle_fail',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_2', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $failPayload)->assertStatus(500);
    Event::assertDispatched(WebhookFailed::class, fn (WebhookFailed $e) => $e->id() === 'evt_lifecycle_fail'
        && $e->exception->getMessage() === 'Listener crashed');
});

it('dispatches webhooks asynchronously when queue processing is enabled and releases dedup lock on permanent failure', function () {
    Queue::fake();
    config(['payrex.webhook.queue' => 'webhooks']);

    $payload = [
        'id' => 'evt_queued_1',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_queued', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertOk()->assertSee('Webhook queued');

    Queue::assertPushedOn('webhooks', ProcessWebhook::class, fn (ProcessWebhook $job) => $job->payload['id'] === 'evt_queued_1'
        && $job->deduplicationKey === 'payrex:webhook:evt_queued_1');

    // In-flight redelivery gets 409
    sendSignedWebhook($this, $payload)->assertStatus(409);

    // Executing the job dispatches events and marks handled
    Event::fake([PaymentIntentSucceeded::class, WebhookReceived::class, WebhookProcessed::class, WebhookFailed::class]);
    $job = new ProcessWebhook($payload, 'payrex:webhook:evt_queued_1');
    $job->handle(app('cache'));

    Event::assertDispatched(PaymentIntentSucceeded::class);
    Event::assertDispatched(WebhookProcessed::class);
    expect(Cache::get('payrex:webhook:evt_queued_1'))->toBe('handled');

    // A stale duplicate calling failed() after another worker succeeded must NEVER wipe the handled marker
    $job->failed(new RuntimeException('Duplicate exceeded attempts'));
    expect(Cache::get('payrex:webhook:evt_queued_1'))->toBe('handled');
    Event::assertNotDispatched(WebhookFailed::class);

    // Permanent failure of an in-flight (processing) event releases the processing marker so a dashboard resend is accepted
    $failedKey = 'payrex:webhook:evt_queued_failed';
    Cache::put($failedKey, 'processing', 300);
    $failedJob = new ProcessWebhook([...$payload, 'id' => 'evt_queued_failed'], $failedKey);
    $failedJob->failed(new RuntimeException('Exhausted retries'));

    expect(Cache::has($failedKey))->toBeFalse();
    Event::assertDispatched(WebhookFailed::class, fn (WebhookFailed $e) => $e->id() === 'evt_queued_failed' && $e->attempt === 1);
});

it('uses a dedicated webhook cache store when configured', function () {
    config([
        'cache.stores.payrex_dedup' => ['driver' => 'array'],
        'payrex.webhook.cache_store' => 'payrex_dedup',
    ]);
    Event::fake();

    $payload = [
        'id' => 'evt_store_test',
        'type' => 'payment_intent.succeeded',
        'data' => ['id' => 'pi_1', 'resource' => 'payment_intent'],
    ];

    sendSignedWebhook($this, $payload)->assertOk();

    expect(Cache::store('payrex_dedup')->get('payrex:webhook:evt_store_test'))->toBe('handled')
        ->and(Cache::has('payrex:webhook:evt_store_test'))->toBeFalse();
});

it('releases the deduplication lock when the queue dispatcher throws during dispatchQueued()', function () {
    $dispatcher = Mockery::mock(Dispatcher::class);
    $dispatcher->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Redis down'));

    $cache = Cache::store();
    $controller = new WebhookController(
        cache: $cache,
        deduplicate: true,
        queue: 'webhooks',
        dispatcher: $dispatcher,
    );

    $payload = WebhookPayload::make('payment_intent.succeeded');
    $request = Request::create('/payrex/webhook', 'POST', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR));

    expect(fn () => $controller($request))->toThrow(RuntimeException::class, 'Redis down')
        ->and($cache->get("payrex:webhook:{$payload['id']}"))->toBeNull();
});

it('rejects JSON array payloads, list data, and non-string types and ignores whitespace-only event IDs', function () {
    Event::fake([WebhookReceived::class, PaymentIntentSucceeded::class]);

    $this->postPayrexWebhook([1, 2, 3])->assertStatus(400);

    sendSignedWebhook($this, ['id' => 'evt_list_data', 'type' => 'payment_intent.succeeded', 'data' => [1, 2, 3]])
        ->assertStatus(400)
        ->assertSee('Malformed webhook payload');

    sendSignedWebhook($this, ['id' => 'evt_bad_type', 'type' => 123, 'data' => ['id' => 'pi_1']])
        ->assertStatus(400)
        ->assertSee('Malformed webhook payload');

    Event::assertNotDispatched(WebhookReceived::class);

    $blankIdPayload = ['id' => '   ', 'type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']];
    sendSignedWebhook($this, $blankIdPayload)->assertOk();
    sendSignedWebhook($this, $blankIdPayload)->assertOk();

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 2);
});

it('throws InvalidArgumentException when payrex.webhook.job does not extend ProcessWebhook', function () {
    config()->set('payrex.webhook.job', stdClass::class);

    expect(fn () => app(WebhookController::class))
        ->toThrow(InvalidArgumentException::class, 'must be');
});
