<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSessionComponent;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Transport\Transport;
use PHPUnit\Framework\AssertionFailedError;

it('answers with realistic data and never touches the network', function () {
    Payrex::fake();

    $intent = Payrex::paymentIntents()->create(
        amount: 25000,
        paymentMethods: [PaymentMethodType::Card],
        description: 'Order 7',
    );

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->id)->toBe('pi_fake_1')
        ->and($intent->amount)->toBe(25000)
        ->and($intent->description)->toBe('Order 7')
        ->and($intent->paymentMethods)->toBe(['card'])
        ->and($intent->clientSecret)->toBe('pi_fake_1_secret_xxxxx')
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
        ->and($customers->data[1]->id)->toBe('cus_fake_2');
});

it('gives each item of a list override its own ID, unless the item sets one', function (array $override) {
    Payrex::fake(['GET customers' => $override]);

    expect(Payrex::customers()->list()->collect()->pluck('id')->all())->toBe(['cus_fake_1', 'cus_ben', 'cus_fake_3']);
})->with([
    'a list of items' => [[['name' => 'Ana'], ['id' => 'cus_ben'], ['name' => 'Cara']]],
    'items under data' => [['data' => [['name' => 'Ana'], ['id' => 'cus_ben'], ['name' => 'Cara']]]],
]);

it('answers lazy() with a sequence of pages whose items set no ID', function () {
    Payrex::fake(['GET customers' => PayrexFake::sequence(
        ['has_more' => true, 'name' => 'Ana'],
        [['name' => 'Ben'], 'has_more' => true],
        [['name' => 'Cara']],
    )]);

    expect(Payrex::customers()->lazy()->pluck('name')->all())->toBe(['Ana', 'Ben', 'Cara']);
    Payrex::assertSent('GET customers', ['after' => 'cus_fake_2']);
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

it('lets has_more in a list override set the flag of the list, merging the rest over the item', function () {
    Payrex::fake(['GET customers' => ['has_more' => true, 'name' => 'Ana']]);

    $customers = Payrex::customers()->list();

    expect($customers->hasMore)->toBeTrue()
        ->and($customers->data)->toHaveCount(1)
        ->and($customers->data[0]->name)->toBe('Ana')
        ->and($customers->data[0]['has_more'])->toBeNull()
        ->and(Payrex::customers()->paginate(1)->hasMorePages())->toBeTrue();
});

it('keeps the items of a list override that also sets has_more', function () {
    Payrex::fake(['GET customers' => [['name' => 'Ana'], ['name' => 'Ben'], 'has_more' => true]]);

    $customers = Payrex::customers()->list();

    expect($customers->hasMore)->toBeTrue()
        ->and($customers->data)->toHaveCount(2)
        ->and($customers->data[0]->name)->toBe('Ana')
        ->and($customers->data[1]->name)->toBe('Ben');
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

    expect(fn () => Payrex::refunds()->create(paymentId: 'pay_1', amount: 999999999, reason: 'others'))
        ->toThrow(function (InvalidRequestException $exception) {
            expect($exception->getMessage())->toBe('Amount is too large.')
                ->and($exception->errorsByParameter())->toBe(['amount' => ['Amount is too large.']]);
        });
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
    app()->make(PayrexClient::class)->customers()->retrieve('cus_2');
    Payrex::customers()->retrieve('cus_3');

    expect(app(Transport::class))->toBe($fake)
        ->and(app(PayrexClient::class))->not->toBe($before)
        ->and(Payrex::recorded())->toHaveCount(3)
        ->and(Payrex::recorded(fn (RecordedRequest $request) => $request->is('GET', 'customers/cus_2')))->toHaveCount(1);
});

it('requires fake() before assertions', function () {
    Payrex::assertNothingSent();
})->throws(LogicException::class, 'Call Payrex::fake() before making assertions.');

it('fails clearly for an endpoint PayRex does not have', function (string $method, string $uri, string $endpoint) {
    expect(fn () => (new PayrexFake)->request($method, $uri))
        ->toThrow(LogicException::class, "PayRex fake has no default response for [{$endpoint}]. Pass one to Payrex::fake().");
})->with([
    'unknown resource' => ['GET', '/not_a_thing', 'GET not_a_thing'],
    'unknown action' => ['POST', '/customers/cus_1/bogus', 'POST customers/cus_1/bogus'],
    'method the resource does not take' => ['DELETE', '/payouts/po_1/transactions/t_1', 'DELETE payouts/po_1/transactions/t_1'],
    'missing ID' => ['GET', '/customers/', 'GET customers/'],
]);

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

it('answers an action with the status PayRex gives after it', function (Closure $action, string $status) {
    Payrex::fake();

    expect($action()->status?->value)->toBe($status);
})->with([
    'attach a payment intent' => [fn () => Payrex::paymentIntents()->attach('pi_1', 'pm_1'), 'processing'],
    'cancel a payment intent' => [fn () => Payrex::paymentIntents()->cancel('pi_1'), 'canceled'],
    'capture a payment intent' => [fn () => Payrex::paymentIntents()->capture('pi_1', 5000), 'succeeded'],
    'cancel a setup intent' => [fn () => Payrex::setupIntents()->cancel('seti_1'), 'canceled'],
    'expire a checkout session' => [fn () => Payrex::checkoutSessions()->expire('cs_1'), 'expired'],
    'create a billing statement' => [fn () => Payrex::billingStatements()->create('cus_1'), 'draft'],
    'finalize a billing statement' => [fn () => Payrex::billingStatements()->finalize('bstm_1'), 'open'],
    'send a billing statement' => [fn () => Payrex::billingStatements()->send('bstm_1'), 'open'],
    'void a billing statement' => [fn () => Payrex::billingStatements()->void('bstm_1'), 'void'],
    'mark a billing statement uncollectible' => [fn () => Payrex::billingStatements()->markUncollectible('bstm_1'), 'uncollectible'],
    'enable a webhook endpoint' => [fn () => Payrex::webhooks()->enable('wh_1'), 'enabled'],
    'disable a webhook endpoint' => [fn () => Payrex::webhooks()->disable('wh_1'), 'disabled'],
]);

it('answers a partial capture with the intent amount unchanged, the captured amount received and nothing left to capture', function () {
    Payrex::fake();

    $intent = Payrex::paymentIntents()->capture('pi_1', 4000);

    expect($intent->amount)->toBe(10000)
        ->and($intent->amountReceived)->toBe(4000)
        ->and($intent->amountCapturable)->toBe(0);
});

it('gives a captured payment intent the payment that captured it', function () {
    Payrex::fake();

    $intent = Payrex::paymentIntents()->capture('pi_1', 4000);

    expect($intent->latestPaymentId)->toBe('pay_1')
        ->and($intent->latestPayment?->status)->toBe(PaymentStatus::Paid)
        ->and($intent->latestPayment?->amount)->toBe(4000)
        ->and($intent->latestPayment?->paymentIntentId)->toBe('pi_1')
        ->and($intent->paymentMethodId)->toBe('pm_1');
});

it('gives a payment intent overridden to succeeded the amount received and the payment', function () {
    Payrex::fake([
        'GET payment_intents/*' => ['status' => 'succeeded', 'amount' => 25000],
        'POST payment_intents/*/attach' => ['status' => 'succeeded'],
    ]);

    $retrieved = Payrex::paymentIntents()->retrieve('pi_7');
    $attached = Payrex::paymentIntents()->attach('pi_8', 'pm_saved');

    expect($retrieved->amountReceived)->toBe(25000)
        ->and($retrieved->latestPaymentId)->toBe('pay_7')
        ->and($retrieved->latestPayment?->amount)->toBe(25000)
        ->and($attached->latestPaymentId)->toBe('pay_8')
        ->and($attached->paymentMethodId)->toBe('pm_saved');
});

it('lets an override of a succeeded payment intent win over the payment it is given', function () {
    Payrex::fake(['GET payment_intents/*' => PayrexFake::sequence(
        ['status' => 'succeeded', 'latest_payment' => null, 'amount_received' => 0],
        ['status' => 'succeeded', 'latest_payment' => ['id' => 'pay_custom']],
        ['status' => 'processing'],
    )]);

    $withoutPayment = Payrex::paymentIntents()->retrieve('pi_1');
    $withOwnPayment = Payrex::paymentIntents()->retrieve('pi_1');

    expect($withoutPayment->latestPaymentId)->toBeNull()
        ->and($withoutPayment->amountReceived)->toBe(0)
        ->and($withOwnPayment->latestPaymentId)->toBe('pay_custom')
        ->and($withOwnPayment->latestPayment?->paymentIntentId)->toBe('pi_1')
        ->and(Payrex::paymentIntents()->retrieve('pi_1')->latestPaymentId)->toBeNull();
});

it('answers a new billing statement as a draft without a payment intent', function () {
    Payrex::fake();

    $statement = Payrex::billingStatements()->create('cus_1');

    expect($statement->isDraft())->toBeTrue()
        ->and($statement->amount)->toBe(0)
        ->and($statement->lineItems)->toBe([])
        ->and($statement->billingStatementUrl)->toContain($statement->id)
        ->and($statement->finalizedAt)->toBeNull()
        ->and($statement->dueAt)->toBeNull()
        ->and($statement->paymentIntent)->toBeNull()
        ->and($statement->paymentIntentId)->toBeNull();
});

it('lets an override win over the status an action gives', function () {
    Payrex::fake(['POST payment_intents/*/cancel' => ['status' => 'processing']]);

    expect(Payrex::paymentIntents()->cancel('pi_1')->status)->toBe(PaymentIntentStatus::Processing);
});

it('answers an attach with processing status while still letting an override win', function () {
    Payrex::fake();

    expect(Payrex::paymentIntents()->attach('pi_1', 'pm_1')->status)->toBe(PaymentIntentStatus::Processing);

    Payrex::fake(['POST payment_intents/*/attach' => ['status' => 'succeeded']]);

    expect(Payrex::paymentIntents()->attach('pi_1', 'pm_1')->status)->toBe(PaymentIntentStatus::Succeeded);
});

it('keeps the webhook secret when the transport is swapped', function () {
    config(['payrex.webhook.secret' => 'whsk_configured']);
    Payrex::fake();

    $payload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']]);

    expect(Payrex::constructEvent($payload, buildWebhookSignature($payload, 'whsk_configured')))->toBeInstanceOf(PaymentIntentSucceeded::class);
});

it('echoes sent line items with unique IDs and computes payment intent amount when a checkout session is created', function () {
    Payrex::fake();

    $session = Payrex::checkoutSessions()->create(
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
        lineItems: [
            ['name' => 'Mug', 'amount' => 30000, 'quantity' => 2],
            ['name' => 'Shipping', 'amount' => 5000, 'quantity' => 1],
        ],
    );

    expect($session->successUrl)->toBe('https://shop.test/ok')
        ->and($session->lineItems)->toHaveCount(2)
        ->and($session->lineItems[0]->name)->toBe('Mug')
        ->and($session->lineItems[0]->amount)->toBe(30000)
        ->and($session->lineItems[0]->quantity)->toBe(2)
        ->and($session->lineItems[0]->id)->not->toBe($session->lineItems[1]->id)
        ->and($session->paymentIntent?->amount)->toBe(65000)
        ->and($session->url)->not->toBeNull();
});

it('gives the payment intent of a created checkout session what PayRex copies to it', function () {
    Payrex::fake();

    $paymentIntent = Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
        paymentMethods: ['maya'],
        currency: 'USD',
        customerId: 'cus_9',
        metadata: ['order_id' => 7],
    )->paymentIntent;

    expect($paymentIntent?->metadata('order_id'))->toBe('7')
        ->and($paymentIntent?->customerId)->toBe('cus_9')
        ->and($paymentIntent?->paymentMethods)->toBe(['maya'])
        ->and($paymentIntent?->currency)->toBe('USD');
});

it('answers a checkout session without a customer and with the sample payment methods when neither was sent', function () {
    Payrex::fake();

    $session = Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
    );

    expect($session->customerId)->toBeNull()
        ->and($session->customer)->toBeNull()
        ->and($session->paymentIntent?->customerId)->toBeNull()
        ->and($session->paymentIntent?->paymentMethods)->toBe(['card', 'gcash']);
});

it('generates unique IDs across multiple POST create calls so unique DB columns never collide', function () {
    Payrex::fake();

    $first = Payrex::customers()->create('Ana', 'ana@example.com');
    $second = Payrex::customers()->create('Ben', 'ben@example.com');

    expect($first->id)->toBe('cus_fake_1')
        ->and($second->id)->toBe('cus_fake_2')
        ->and($first->id)->not->toBe($second->id);
});

it('keeps the metadata when an update gives none, because PayRex receives nothing to clear', function () {
    Payrex::fake(['PUT refunds/*' => fn (RecordedRequest $request): array => ['description' => isset($request['metadata']) ? 'received' : 'not received']]);

    $refund = Payrex::refunds()->update('re_1', metadata: []);

    expect($refund->description)->toBe('not received');
    Payrex::assertSentExactly('PUT refunds/re_1', []);
});

it('stringifies boolean metadata values the same way real PayRex does', function () {
    Payrex::fake();

    $intent = Payrex::paymentIntents()->create(10000, metadata: ['gift' => true, 'rush' => false, 'order_id' => 7]);

    expect($intent->metadata)->toBe(['gift' => 'true', 'rush' => 'false', 'order_id' => '7']);
});

it('deep-merges nested associative overrides without wiping sibling relation fields', function () {
    Payrex::fake([
        'GET payment_intents/*' => ['customer' => ['email' => 'vip@example.com']],
    ]);

    $intent = Payrex::paymentIntents()->retrieve('pi_1');

    expect($intent->customer)->toBeInstanceOf(Customer::class)
        ->and($intent->customer?->id)->toBe('cus_xxxxx')
        ->and($intent->customer?->email)->toBe('vip@example.com')
        ->and($intent->customer?->name)->toBe('Juan Dela Cruz');
});

it('reads a data object in an override as its array', function () {
    Payrex::fake(['GET payments/*' => ['customer' => Customer::from(['id' => 'cus_mine', 'name' => 'Ana'])]]);

    $payment = Payrex::payments()->retrieve('pay_1');

    expect($payment->customer?->name)->toBe('Ana')
        ->and($payment->customerId)->toBe('cus_mine');
});

it('asserts how many times a request was sent', function () {
    Payrex::fake();

    Payrex::customers()->retrieve('cus_1');
    Payrex::customers()->retrieve('cus_2');
    Payrex::paymentIntents()->create(15000);

    Payrex::assertSentTimes('GET customers/*', 2);
    Payrex::assertSentTimes('POST payment_intents', 1, ['amount' => 15000]);

    expect(fn () => Payrex::assertSentTimes('GET customers/*', 3))->toThrow(AssertionFailedError::class);
});

it('asserts the secret key a request was sent with', function () {
    Payrex::fake();

    Payrex::withSecretKey('sk_test_tenant_a')->paymentIntents()->create(15000);

    Payrex::assertSentWithSecretKey('sk_test_tenant_a', 'POST payment_intents', ['amount' => 15000]);

    expect(fn () => Payrex::assertSentWithSecretKey('sk_test_other'))->toThrow(AssertionFailedError::class);
});

it('asserts a parameter by the text PayRex receives, whatever its PHP type', function () {
    Payrex::fake();

    Payrex::paymentIntents()->create(5000, metadata: ['order_id' => 1042]);

    Payrex::assertSent('POST payment_intents', ['metadata.order_id' => '1042', 'amount' => '5000']);
    Payrex::assertSentExactly('POST payment_intents', ['amount' => 5000, 'currency' => 'PHP', 'metadata' => ['order_id' => '1042']]);
    Payrex::assertNotSent('POST payment_intents', ['metadata.order_id' => '1043']);
});

it('answers with the customer a request names by ID', function (Closure $request) {
    Payrex::fake();

    expect($request()->customerId)->toBe('cus_mine');
})->with([
    'create a payment intent' => [fn () => Payrex::paymentIntents()->create(5000, customerId: 'cus_mine')],
    'update a payment intent' => [fn () => Payrex::paymentIntents()->update('pi_1', customerId: 'cus_mine')],
    'create a setup intent' => [fn () => Payrex::setupIntents()->create('cus_mine')],
    'create a billing statement' => [fn () => Payrex::billingStatements()->create('cus_mine')],
    'create a customer session' => [fn () => Payrex::customerSessions()->create('cus_mine')],
    'create a checkout session' => [fn () => Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
        customerId: 'cus_mine',
    )],
]);

it('gives the nested object of a relation the ID the request names, keeping its other attributes', function () {
    Payrex::fake();

    $statement = Payrex::billingStatements()->create('cus_mine');

    expect($statement->customer?->id)->toBe('cus_mine')
        ->and($statement->customer?->name)->toBe('Ana Garcia');
});

it('keeps the sample ID of a relation when the ID sent for it is not text', function () {
    Payrex::fake();

    $paymentIntent = Payrex::paymentIntents()->create(5000, params: ['customer_id' => 42]);

    expect($paymentIntent->customer?->id)->toBe('cus_xxxxx');
});

it('answers a request with a numeric parameter name', function () {
    Payrex::fake();

    $paymentIntent = Payrex::paymentIntents()->create(5000, params: ['7' => 'x']);

    expect($paymentIntent->amount)->toBe(5000);
});

it('adds no ID to a related object that PayRex sends without one', function () {
    Payrex::fake();

    $session = Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
        customerId: 'cus_mine',
    );

    expect($session['customer'])->not->toHaveKey('id')
        ->and($session->customer?->id)->toBe('cus_mine');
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
    ['GET', 'https://evil.test/steal', 'PayRex request paths must be relative to the API base URL; [https://evil.test/steal] given.'],
    ['POST', '//evil.test/steal', 'PayRex request paths must be relative to the API base URL; [//evil.test/steal] given.'],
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

it('builds the error body PayRex sends, with a parameter only when one is given', function () {
    expect(PayrexFake::error(400, 'parameter_invalid', 'Amount is too large.')->body)
        ->toBe(['errors' => [['code' => 'parameter_invalid', 'detail' => 'Amount is too large.']]])
        ->and(PayrexFake::error(400, 'parameter_invalid', '', 'amount')->body)
        ->toBe(['errors' => [['code' => 'parameter_invalid', 'detail' => '', 'parameter' => 'amount']]]);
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

it('records a filtered list of line items as the list it is sent as', function () {
    Payrex::fake();

    $lineItems = array_filter([
        ['name' => 'Free gift', 'amount' => 0, 'quantity' => 1],
        ['name' => 'Premium Plan', 'amount' => 99900, 'quantity' => 1],
    ], fn (array $lineItem): bool => $lineItem['amount'] > 0);

    Payrex::checkoutSessions()->create($lineItems, 'https://shop.test/success', 'https://shop.test/cancel');

    Payrex::assertSent('POST checkout_sessions', ['line_items.0.amount' => 99900]);
});

it('answers a route with each response of a sequence in turn', function () {
    Payrex::fake([
        'GET payment_intents/*' => PayrexFake::sequence(
            ['status' => 'processing'],
            ['status' => 'succeeded'],
            null,
            PayrexFake::error(404, ErrorCode::ResourceNotFound, 'The payment intent does not exist.'),
        ),
    ]);

    expect(Payrex::paymentIntents()->retrieve('pi_1')->status)->toBe(PaymentIntentStatus::Processing)
        ->and(Payrex::paymentIntents()->retrieve('pi_1')->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and(Payrex::paymentIntents()->retrieve('pi_1')->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod)
        ->and(fn () => Payrex::paymentIntents()->retrieve('pi_1'))->toThrow(ResourceNotFoundException::class, 'The payment intent does not exist.')
        ->and(fn () => Payrex::paymentIntents()->retrieve('pi_2'))->toThrow(OutOfBoundsException::class, 'The PayRex fake sequence for [GET payment_intents/pi_2] has no response left: it had 4.');
});

it('shares a sequence with a copy made by withSecretKey()', function () {
    Payrex::fake(['POST refunds' => PayrexFake::sequence(['status' => 'pending'], ['status' => 'succeeded'])]);

    expect(Payrex::refunds()->create('pay_1', 5000, RefundReason::Others)->status->value)->toBe('pending')
        ->and(Payrex::withSecretKey('sk_test_tenant')->refunds()->create('pay_2', 5000, RefundReason::Others)->status->value)->toBe('succeeded');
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
        ->and($fake->recorded()[0]->secretKey())->toBe('sk_test_tenant')
        ->and($fake->recorded()[1]->secretKey())->toBeNull();

    Payrex::assertSent(fn (RecordedRequest $request) => $request->secretKey() === 'sk_test_tenant' && $request->is('GET', 'customers/cus_1'));
    Payrex::assertSentCount(2);
});

it('records the requests of a copy of a copy on the original fake', function () {
    $fake = Payrex::fake();

    $fake->withSecretKey('sk_test_a')->withSecretKey('sk_test_b')->request('GET', '/customers/cus_1');

    expect($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->secretKey())->toBe('sk_test_b');
});

it('refuses an empty secret key for a copy', function (string $secretKey) {
    Payrex::fake();

    Payrex::withSecretKey($secretKey);
})->with(['', '   '])->throws(InvalidArgumentException::class, 'PayRex secret key cannot be empty.');

it('does not show the secret key of a copy in a failure message', function () {
    Payrex::fake();

    Payrex::withSecretKey('sk_test_tenant')->customers()->retrieve('cus_1');

    expect(fn () => Payrex::assertNothingSent())->toThrow(function (AssertionFailedError $exception) {
        expect($exception->getMessage())->toContain('GET customers/cus_1 [] (sent with another secret key)')
            ->not->toContain('sk_test_tenant');
    });
});

it('stays active after app()->forgetScopedInstances()', function () {
    Payrex::fake();

    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();
    Payrex::customers()->create('Ana', 'ana@example.com');

    Payrex::assertSent('POST customers');
});

it('gives every checkout session a page and a payment intent of its own', function () {
    Payrex::fake();

    [$first, $second] = Collection::times(2, fn (): CheckoutSession => Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 5000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
    ))->all();

    expect($first->id)->not->toBe($second->id)
        ->and($first->paymentIntentId)->not->toBe($second->paymentIntentId)
        ->and($first->url)->toContain($first->clientSecret)
        ->and($first->url)->not->toBe($second->url);
});

it('gives sample resources dates that are still ahead', function () {
    Payrex::fake();

    expect(Payrex::checkoutSessions()->retrieve('cs_1')->expiresAt?->isFuture())->toBeTrue()
        ->and(Payrex::customerSessions()->retrieve('cus_s_1')->isExpired())->toBeFalse()
        ->and(Payrex::billingStatements()->retrieve('bstm_1')->isOverdue())->toBeFalse();
});

it('answers the billing details sent for a customer as its billing', function () {
    Payrex::fake();

    $customer = Payrex::customers()->create('Ana', 'ana@example.com', billingDetails: BillingDetails::make(
        phone: '+639171234567',
        address: Address::make(city: 'Makati', country: 'PH'),
    ));

    expect($customer->billing?->phone)->toBe('+639171234567')
        ->and($customer->billing?->address?->city)->toBe('Makati');
});

it('gives a payment intent overridden to awaiting_capture an amount to capture and a deadline', function (array $override, int $amountCapturable, bool $canBeCaptured) {
    Payrex::fake(['GET payment_intents/pi_1' => ['status' => 'awaiting_capture', 'amount' => 35000, ...$override]]);

    $paymentIntent = Payrex::paymentIntents()->retrieve('pi_1');

    expect($paymentIntent->amountCapturable)->toBe($amountCapturable)
        ->and($paymentIntent->captureBeforeAt)->not->toBeNull()
        ->and($paymentIntent->canBeCaptured())->toBe($canBeCaptured);
})->with([
    'status alone' => [[], 35000, true],
    'its own amount' => [['amount_capturable' => 5000], 5000, true],
    'a deadline that passed' => [['capture_before_at' => 1700000000], 35000, false],
]);

it('answers a customer session with the list of components PayRex gives', function () {
    Payrex::fake();

    $session = Payrex::customerSessions()->create('cus_1', components: ['payment_element' => ['payment_method_save' => 'enabled']]);

    expect($session->components)->not->toBeEmpty()
        ->toContainOnlyInstancesOf(CustomerSessionComponent::class);
});

it('gives a resource with an overridden ID a client secret and a page that belong to it', function () {
    Payrex::fake(['GET checkout_sessions/*' => ['id' => 'cs_override_1']]);

    $session = Payrex::checkoutSessions()->retrieve('cs_1');

    expect($session->clientSecret)->toStartWith('cs_override_1_secret_')
        ->and($session->url)->toContain($session->clientSecret);
});

it('refuses a parameter the HTTP transport cannot send', function () {
    Payrex::fake();

    Payrex::request('POST', '/customers', ['bad' => new stdClass]);
})->throws(InvalidArgumentException::class, 'stdClass given');

it('names the request that assertSentWithSecretKey() did not find', function () {
    Payrex::fake();

    Payrex::assertSentWithSecretKey('sk_test_other', 'POST refunds', ['amount' => 500]);
})->throws(AssertionFailedError::class, 'POST refunds');

it('asserts that a secret key sent any request, or one with the given parameters', function () {
    Payrex::fake();

    Payrex::withSecretKey('sk_test_tenant')->customers()->create('Ana', 'ana@example.com');

    Payrex::assertSentWithSecretKey('  sk_test_tenant  ');
    Payrex::assertSentWithSecretKey('sk_test_tenant', params: ['name' => 'Ana']);

    expect(fn () => Payrex::assertSentWithSecretKey('sk_test_other'))->toThrow(AssertionFailedError::class)
        ->and(fn () => Payrex::assertSentWithSecretKey('sk_test_tenant', params: ['name' => 'Ben']))->toThrow(AssertionFailedError::class);
});

it('echoes the description and image of sent line items, and reads amounts given as text', function () {
    Payrex::fake();

    $session = Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => '30000', 'quantity' => '2', 'description' => 'Blue', 'image' => 'https://shop.test/mug.png'], ['name' => 'Card']],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
    );

    expect($session->lineItems[0]->description)->toBe('Blue')
        ->and($session->lineItems[0]->image)->toBe('https://shop.test/mug.png')
        ->and($session->lineItems[0]->amount)->toBe(30000)
        ->and($session->lineItems[1]->quantity)->toBe(1)
        ->and($session->paymentIntent?->amount)->toBe(60000);
});

it('works in the mode of the secret key', function (string $secretKey, bool $live, bool $test) {
    config(['payrex.secret_key' => $secretKey]);
    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();
    Payrex::fake();

    expect(Payrex::isLiveMode())->toBe($live)
        ->and(Payrex::isTestMode())->toBe($test)
        ->and(Payrex::withSecretKey('sk_live_other')->isLiveMode())->toBeTrue()
        ->and(Payrex::withSecretKey('sk_live_other')->isTestMode())->toBeFalse()
        ->and(Payrex::withSecretKey('sk_test_other')->isTestMode())->toBeTrue()
        ->and(Payrex::withSecretKey('sk_test_other')->isLiveMode())->toBeFalse();
})->with([
    'live' => ['sk_live_1', true, false],
    'test' => ['sk_test_1', false, true],
    'none' => ['', false, false],
]);
