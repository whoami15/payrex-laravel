<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Transport\Transport;
use PHPUnit\Framework\AssertionFailedError;

it('answers with realistic data and never touches the network', function () {
    Http::preventStrayRequests();
    Payrex::fake();

    $intent = Payrex::paymentIntents()->create(
        amount: 25000,
        paymentMethods: [PaymentMethodType::Card],
        description: 'Order 7',
    );

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->amount)->toBe(25000)
        ->and($intent->description)->toBe('Order 7')
        ->and($intent->paymentMethods)->toBe(['card'])
        ->and($intent->clientSecret)->toBe('pi_xxxxx_secret_xxxxx')
        ->and($intent->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod);

    Http::assertNothingSent();
});

it('uses the ID from the request path', function () {
    Payrex::fake();

    expect(Payrex::paymentIntents()->retrieve('pi_custom')->id)->toBe('pi_custom')
        ->and(Payrex::paymentIntents()->cancel('pi_other')->id)->toBe('pi_other');
});

it('gives a resource from the request path a client secret that belongs to its ID', function () {
    Payrex::fake();

    expect(Payrex::paymentIntents()->retrieve('pi_custom')->clientSecret)->toBe('pi_custom_secret_xxxxx')
        ->and(Payrex::setupIntents()->retrieve('si_custom')->clientSecret)->toBe('si_custom_secret_xxxxx')
        ->and(Payrex::checkoutSessions()->retrieve('cs_custom')->clientSecret)->toBe('cs_custom_secret_xxxxx')
        ->and(Payrex::customerSessions()->retrieve('cus_s_custom')->clientSecret)->toBe('cus_s_custom_secret_xxxxx')
        ->and(Payrex::paymentIntents()->retrieveByClientSecret('pi_custom_secret_xxxxx')->id)->toBe('pi_custom');
});

it('lets an override set the client secret of a resource from the request path', function () {
    Payrex::fake(['GET payment_intents/pi_custom' => ['client_secret' => 'pi_custom_secret_abc']]);

    expect(Payrex::paymentIntents()->retrieve('pi_custom')->clientSecret)->toBe('pi_custom_secret_abc');
});

it('merges overrides by path pattern, first match wins', function () {
    Payrex::fake([
        'POST payment_intents/*/cancel' => ['status' => 'canceled'],
        'payment_intents/*' => ['status' => 'succeeded'],
    ]);

    expect(Payrex::paymentIntents()->cancel('pi_1')->status)->toBe(PaymentIntentStatus::Canceled)
        ->and(Payrex::paymentIntents()->retrieve('pi_1')->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and(Payrex::paymentIntents()->create(amount: 10000)->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod);
});

it('returns lists, with items from an override', function () {
    Payrex::fake(['GET customers' => [['name' => 'Ana'], ['name' => 'Ben']]]);

    $customers = Payrex::customers()->list();

    expect($customers->hasMore)->toBeFalse()
        ->and($customers->data)->toHaveCount(2)
        ->and($customers->data[0])->toBeInstanceOf(Customer::class)
        ->and($customers->data[1]->name)->toBe('Ben')
        ->and($customers->data[1]->id)->toBe('cus_xxxxx');
});

it('returns one default item for a list without an override', function () {
    Payrex::fake();

    expect(Payrex::customers()->paymentMethods('cus_1')->data)->toHaveCount(1)
        ->and(Payrex::payoutTransactions()->list('po_1')->data)->toHaveCount(1);
});

it('lets a list override set the top-level keys', function () {
    Payrex::fake(['GET customers' => ['has_more' => true, 'data' => []]]);

    $customers = Payrex::customers()->list();

    expect($customers->hasMore)->toBeTrue()->and($customers->data)->toBe([]);
});

it('returns deleted resources', function () {
    Payrex::fake();

    $deleted = Payrex::customers()->delete('cus_9');

    expect($deleted)->toBeInstanceOf(DeletedResource::class)
        ->and($deleted->id)->toBe('cus_9')
        ->and($deleted->resource)->toBe('customer')
        ->and($deleted->deleted)->toBeTrue()
        ->and(Payrex::customers()->deletePaymentMethod('cus_9', 'pm_9')->id)->toBe('pm_9');
});

it('throws a configured error with the class that matches its status', function () {
    Payrex::fake(['refunds' => PayrexFake::error(400, 'parameter_invalid', 'Amount is too large.', 'amount')]);

    try {
        Payrex::refunds()->create(paymentId: 'pay_1', amount: 999999999, reason: 'others');
    } catch (InvalidRequestException $exception) {
        $caught = $exception;
    }

    expect($caught ?? null)->toBeInstanceOf(InvalidRequestException::class)
        ->and($caught->getMessage())->toBe('Amount is too large.')
        ->and($caught->errorsByParameter())->toBe(['amount' => ['Amount is too large.']]);
});

it('resolves a closure with the recorded request', function () {
    Payrex::fake(['payment_intents' => fn (RecordedRequest $request) => ['amount' => $request['amount'] * 2]]);

    expect(Payrex::paymentIntents()->create(amount: 100)->amount)->toBe(200);
});

it('records normalized requests for assertions', function () {
    Payrex::fake();

    Payrex::refunds()->create(paymentId: 'pay_1', amount: 5000, reason: RefundReason::RequestedByCustomer);

    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('POST', 'refunds')
        && $request['amount'] === 5000
        && $request['reason'] === 'requested_by_customer'
        && $request['currency'] === 'PHP');
    Payrex::assertNotSent(fn (RecordedRequest $request) => $request->is('POST', 'payment_intents'));
    Payrex::assertSentCount(1);
});

it('fails assertions that do not hold', function () {
    Payrex::fake();

    expect(fn () => Payrex::assertSent(fn () => true))->toThrow(AssertionFailedError::class, 'An expected PayRex request was not sent.');

    Payrex::assertNothingSent();
    Payrex::customers()->retrieve('cus_1');

    expect(fn () => Payrex::assertNothingSent())->toThrow(AssertionFailedError::class)
        ->and(fn () => Payrex::assertSentCount(2))->toThrow(AssertionFailedError::class, 'Expected 2 PayRex requests, 1 were sent.')
        ->and(fn () => Payrex::assertNotSent(fn () => true))->toThrow(AssertionFailedError::class);
});

it('replaces the client everywhere it is resolved', function () {
    $before = app(PayrexClient::class);
    $fake = Payrex::fake();

    app(PayrexClient::class)->customers()->retrieve('cus_1');
    app('payrex')->customers()->retrieve('cus_2');
    Payrex::customers()->retrieve('cus_3');

    expect(app(Transport::class))->toBe($fake)
        ->and(app(PayrexClient::class))->not->toBe($before)
        ->and($fake->recorded())->toHaveCount(3)
        ->and($fake->recorded(fn (RecordedRequest $request) => $request->is('GET', 'customers/cus_2')))->toHaveCount(1);
});

it('requires fake() before assertions', function () {
    Payrex::assertNothingSent();
})->throws(LogicException::class, 'Call Payrex::fake() before making assertions.');

it('fails clearly for an endpoint it does not know', function () {
    (new PayrexFake)->request('GET', '/not_a_thing');
})->throws(LogicException::class, 'PayRex fake has no default response for [GET not_a_thing]. Pass one to Payrex::fake().');

it('accepts an override for an endpoint it does not know', function () {
    $fake = new PayrexFake(['not_a_thing' => ['id' => 'x_1', 'resource' => 'thing']]);

    expect($fake->request('GET', '/not_a_thing'))->toBe(['id' => 'x_1', 'resource' => 'thing']);
});

it('has a default response for every endpoint the package calls', function (string $method, string $path, string $resource) {
    $payload = (new PayrexFake)->request($method, $path);

    expect($payload['resource'])->toBe($resource);
})->with([
    ['POST', '/payment_intents', 'payment_intent'],
    ['GET', '/payment_intents/pi_1', 'payment_intent'],
    ['PUT', '/payment_intents/pi_1', 'payment_intent'],
    ['POST', '/payment_intents/pi_1/cancel', 'payment_intent'],
    ['POST', '/payment_intents/pi_1/capture', 'payment_intent'],
    ['POST', '/payment_intents/pi_1/attach', 'payment_intent'],
    ['GET', '/payments/pay_1', 'payment'],
    ['PUT', '/payments/pay_1', 'payment'],
    ['POST', '/refunds', 'refund'],
    ['PUT', '/refunds/re_1', 'refund'],
    ['POST', '/customers', 'customer'],
    ['GET', '/customers', 'list'],
    ['GET', '/customers/cus_1', 'customer'],
    ['PUT', '/customers/cus_1', 'customer'],
    ['DELETE', '/customers/cus_1', 'customer'],
    ['GET', '/customers/cus_1/payment_methods', 'list'],
    ['DELETE', '/customers/cus_1/payment_methods/pm_1', 'payment_method'],
    ['POST', '/customer_sessions', 'customer_session'],
    ['GET', '/customer_sessions/cus_s_1', 'customer_session'],
    ['POST', '/setup_intents', 'setup_intent'],
    ['GET', '/setup_intents/si_1', 'setup_intent'],
    ['POST', '/setup_intents/si_1/cancel', 'setup_intent'],
    ['POST', '/checkout_sessions', 'checkout_session'],
    ['GET', '/checkout_sessions', 'list'],
    ['GET', '/checkout_sessions/cs_1', 'checkout_session'],
    ['POST', '/checkout_sessions/cs_1/expire', 'checkout_session'],
    ['POST', '/billing_statements', 'billing_statement'],
    ['GET', '/billing_statements', 'list'],
    ['GET', '/billing_statements/bstm_1', 'billing_statement'],
    ['PUT', '/billing_statements/bstm_1', 'billing_statement'],
    ['DELETE', '/billing_statements/bstm_1', 'billing_statement'],
    ['POST', '/billing_statements/bstm_1/finalize', 'billing_statement'],
    ['POST', '/billing_statements/bstm_1/void', 'billing_statement'],
    ['POST', '/billing_statements/bstm_1/mark_uncollectible', 'billing_statement'],
    ['POST', '/billing_statements/bstm_1/send', 'billing_statement'],
    ['POST', '/billing_statement_line_items', 'billing_statement_line_item'],
    ['PUT', '/billing_statement_line_items/bstm_li_1', 'billing_statement_line_item'],
    ['DELETE', '/billing_statement_line_items/bstm_li_1', 'billing_statement_line_item'],
    ['GET', '/payouts/po_1/transactions', 'list'],
    ['POST', '/webhooks', 'webhook'],
    ['GET', '/webhooks', 'list'],
    ['GET', '/webhooks/wh_1', 'webhook'],
    ['PUT', '/webhooks/wh_1', 'webhook'],
    ['DELETE', '/webhooks/wh_1', 'webhook'],
    ['POST', '/webhooks/wh_1/enable', 'webhook'],
    ['POST', '/webhooks/wh_1/disable', 'webhook'],
]);

it('keeps the currency and webhook secret when the transport is swapped', function () {
    config(['payrex.currency' => 'USD', 'payrex.webhook.secret' => 'whsk_configured']);
    Payrex::fake();

    $payload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']]);

    expect(Payrex::defaultCurrency())->toBe('USD')
        ->and(Payrex::constructEvent($payload, buildWebhookSignature($payload, 'whsk_configured')))->toBeInstanceOf(PaymentIntentSucceeded::class);
});

it('keeps the stub line items when a checkout session is created', function () {
    Payrex::fake();

    $session = Payrex::checkoutSessions()->create(
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
    );

    expect($session->successUrl)->toBe('https://shop.test/ok')
        ->and($session->lineItems[0]->id)->toBe('cs_li_xxxxx')
        ->and($session->url)->not->toBeNull();
});

it('answers a raw request from an override and records it', function () {
    Payrex::fake(['payment_links' => ['id' => 'plink_1', 'resource' => 'payment_link', 'url' => 'https://pay.test/l/1']]);

    $response = Payrex::request('POST', '/payment_links', ['amount' => 10000]);

    expect($response['url'])->toBe('https://pay.test/l/1')
        ->and($response->toObject()->id)->toBe('plink_1');

    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('POST', 'payment_links') && $request['amount'] === 10000);
});

it('asks for fake() before assertions even when no secret key is configured', function () {
    config(['payrex.secret_key' => '']);

    Payrex::assertNothingSent();
})->throws(LogicException::class, 'Call Payrex::fake() before making assertions.');

it('refuses the requests the HTTP transport refuses', function (string $method, string $uri, string $message) {
    $fake = Payrex::fake(['*' => ['id' => 'x_1']]);

    expect(fn () => Payrex::request($method, $uri))->toThrow(InvalidArgumentException::class, $message)
        ->and($fake->recorded())->toBe([]);
})->with([
    ['PATCH', '/payment_intents/pi_1', 'Unsupported HTTP method: PATCH'],
    ['GET', 'https://evil.test/steal', 'PayRex request paths must be relative to the API base URL.'],
    ['POST', '//evil.test/steal', 'PayRex request paths must be relative to the API base URL.'],
]);

it('records the method in upper case', function () {
    $fake = Payrex::fake();

    Payrex::request('get', '/customers/cus_1');

    expect($fake->recorded()[0]->method)->toBe('GET');
});

it('builds an error from an error code enum', function () {
    $exception = PayrexFake::error(400, ErrorCode::ParameterInvalid, 'Amount is too large.', 'amount');

    expect($exception)->toBeInstanceOf(InvalidRequestException::class)
        ->and($exception->hasErrorCode(ErrorCode::ParameterInvalid))->toBeTrue();
});

it('refuses an empty ID the same way the real client does', function () {
    Payrex::fake();

    expect(fn () => Payrex::customers()->retrieve(''))->toThrow(InvalidArgumentException::class, '[] is not a valid PayRex resource ID.');

    Payrex::assertNothingSent();
});

it('reads a query string in the path as parameters', function () {
    $fake = Payrex::fake();

    $customers = Payrex::request('GET', '/customers?limit=5&email=ana@example.com', ['after' => 'cus_1'])->toCollection();

    expect($customers->data)->toHaveCount(1)
        ->and($fake->recorded()[0]->path)->toBe('customers')
        ->and($fake->recorded()[0]->params)->toBe(['limit' => '5', 'email' => 'ana@example.com', 'after' => 'cus_1']);
});

it('answers with the default payload when a closure returns null', function () {
    Payrex::fake(['customers/*' => fn (RecordedRequest $request) => $request->path === 'customers/cus_vip' ? ['name' => 'VIP'] : null]);

    expect(Payrex::customers()->retrieve('cus_vip')->name)->toBe('VIP')
        ->and(Payrex::customers()->retrieve('cus_1')->name)->toBe('Juan Dela Cruz');
});

it('refuses a response that is not a payload', function () {
    Payrex::fake(['customers/*' => fn () => 'cus_1']);

    Payrex::customers()->retrieve('cus_1');
})->throws(LogicException::class, 'The PayRex fake response for [customers/*] must be an array, a Throwable or null (for the default payload); string given.');

it('asserts a request by its method and path, with the parameters it was sent with', function () {
    Payrex::fake();

    Payrex::refunds()->create('pay_1', 5000, RefundReason::RequestedByCustomer, metadata: ['order_id' => '7']);

    Payrex::assertSent('POST refunds');
    Payrex::assertSent('refunds', ['amount' => 5000, 'reason' => RefundReason::RequestedByCustomer, 'metadata.order_id' => '7']);
    Payrex::assertSent('POST refunds', ['description' => null]);
    Payrex::assertNotSent('POST refunds', ['amount' => 1000]);
    Payrex::assertNotSent('POST payment_intents');
    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('POST', 'refunds'), ['payment_id' => 'pay_1']);
});

it('asserts a request with exactly the parameters it was sent with', function () {
    Payrex::fake();

    Payrex::refunds()->create('pay_1', 5000, RefundReason::RequestedByCustomer, metadata: ['order_id' => '7']);
    Payrex::paymentIntents()->cancel('pi_1');

    $sent = [
        'payment_id' => 'pay_1',
        'amount' => 5000,
        'reason' => RefundReason::RequestedByCustomer,
        'metadata' => ['order_id' => '7'],
        'currency' => 'PHP',
    ];

    Payrex::assertSentExactly('POST refunds', $sent);
    Payrex::assertSentExactly(fn (RecordedRequest $request) => $request->is('POST', 'refunds'), $sent);
    Payrex::assertSentExactly('POST payment_intents/*/cancel', []);

    expect(fn () => Payrex::assertSentExactly('POST refunds', ['payment_id' => 'pay_1', 'amount' => 5000]))->toThrow(
        AssertionFailedError::class,
        "An expected PayRex request was not sent: [POST refunds] with exactly {\"payment_id\":\"pay_1\",\"amount\":5000}.\nSent PayRex requests:\n  POST refunds {\"payment_id\":\"pay_1\",\"amount\":5000,\"reason\":\"requested_by_customer\",\"metadata\":{\"order_id\":\"7\"},\"currency\":\"PHP\"}",
    )->and(fn () => Payrex::assertSentExactly('POST refunds', []))->toThrow(
        AssertionFailedError::class,
        'An expected PayRex request was not sent: [POST refunds] with no parameters.',
    );
});

it('lists the requests that were sent when an assertion fails', function () {
    Payrex::fake();

    Payrex::paymentIntents()->create(10000, description: 'Order 7');

    expect(fn () => Payrex::assertSent('POST payment_intents', ['amount' => 20000]))->toThrow(
        AssertionFailedError::class,
        "An expected PayRex request was not sent: [POST payment_intents] with {\"amount\":20000}.\nSent PayRex requests:\n  POST payment_intents {\"amount\":10000,\"description\":\"Order 7\",\"currency\":\"PHP\"}",
    )->and(fn () => Payrex::assertNotSent('POST payment_intents'))->toThrow(
        AssertionFailedError::class,
        'An unexpected PayRex request was sent: [POST payment_intents].',
    );
});

it('says no requests were sent when an assertion fails without any', function () {
    Payrex::fake();

    expect(fn () => Payrex::assertSent('POST refunds'))->toThrow(
        AssertionFailedError::class,
        "An expected PayRex request was not sent: [POST refunds].\nNo PayRex requests were sent.",
    );
});

it('records the requests of a client made with withSecretKey() and marks them with the key', function () {
    $fake = Payrex::fake(['GET customers/*' => ['name' => 'Tenant customer']]);

    $customer = Payrex::withSecretKey('sk_test_tenant')->customers()->retrieve('cus_1');
    Payrex::customers()->retrieve('cus_2');

    expect($customer->name)->toBe('Tenant customer')
        ->and($fake->recorded())->toHaveCount(2)
        ->and($fake->recorded()[0]->secretKey)->toBe('sk_test_tenant')
        ->and($fake->recorded()[1]->secretKey)->toBeNull();

    Payrex::assertSent(fn (RecordedRequest $request) => $request->secretKey === 'sk_test_tenant' && $request->is('GET', 'customers/cus_1'));
    Payrex::assertSentCount(2);
});

it('records the requests of a copy of a copy on the original fake', function () {
    $fake = Payrex::fake();

    $fake->withSecretKey('sk_test_a')->withSecretKey('sk_test_b')->request('GET', '/customers/cus_1');

    expect($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->secretKey)->toBe('sk_test_b');
});

it('refuses an empty secret key for a copy', function () {
    Payrex::fake();

    Payrex::withSecretKey('');
})->throws(InvalidArgumentException::class, 'PayRex secret key cannot be empty.');

it('does not show the secret key of a copy in a failure message', function () {
    Payrex::fake();

    Payrex::withSecretKey('sk_test_tenant')->customers()->retrieve('cus_1');

    expect(fn () => Payrex::assertNothingSent())->toThrow(function (AssertionFailedError $exception) {
        expect($exception->getMessage())->toContain('GET customers/cus_1 [] (sent with another secret key)')
            ->not->toContain('sk_test_tenant');
    });
});
