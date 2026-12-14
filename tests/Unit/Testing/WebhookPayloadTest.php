<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;
use LegionHQ\LaravelPayrex\WebhookSignature;

it('builds an envelope with consistent test identifiers', function () {
    $payload = WebhookPayload::make(WebhookEventType::PaymentIntentSucceeded);

    expect($payload['id'])->toStartWith('evt_test_')
        ->and($payload['resource'])->toBe('event')
        ->and($payload['type'])->toBe('payment_intent.succeeded')
        ->and($payload['livemode'])->toBeFalse()
        ->and($payload['previous_attributes'])->toBe([])
        ->and($payload['data']['id'])->toStartWith('pi_test_')
        ->and($payload['data']['client_secret'])->toStartWith($payload['data']['id'].'_secret_test_')
        ->and(json_encode($payload))->not->toContain('xxxxx');
});

it('adjusts the resource to the event and applies overrides last', function () {
    $event = PayrexEvent::constructFrom(WebhookPayload::make('payment_intent.succeeded', ['amount' => 5000, 'metadata' => ['order_id' => '42']]));

    expect($event->data())->toBeInstanceOf(PaymentIntent::class)
        ->and($event->data()->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and($event->data()->amount)->toBe(5000)
        ->and($event->data()->amountReceived)->toBe(5000)
        ->and($event->data()->metadata)->toBe(['order_id' => '42']);
});

it('builds a hydratable payload for every event type', function (WebhookEventType $type) {
    $event = PayrexEvent::constructFrom(WebhookPayload::make($type));

    expect($event)->toBeInstanceOf($type->eventClass())
        ->and($event->data()->id)->not->toBe('');
})->with(WebhookEventType::cases());

it('builds draft and open billing statements', function () {
    $draft = BillingStatement::from(WebhookPayload::make('billing_statement.created')['data']);
    $open = BillingStatement::from(WebhookPayload::make('billing_statement.finalized')['data']);

    expect($draft->status)->toBe(BillingStatementStatus::Draft)
        ->and($draft->amount)->toBe(0)
        ->and($draft->lineItems)->toBe([])
        ->and($draft->dueAt)->toBeNull()
        ->and($draft->paymentIntent)->toBeNull()
        ->and($open->status)->toBe(BillingStatementStatus::Open)
        ->and($open->paymentIntent)->not->toBeNull();
});

it('builds a payload for an event type it has no stub for', function () {
    $payload = WebhookPayload::make('cash_balance.funds_available');

    expect($payload['data']['id'])->toStartWith('cb_test_')
        ->and($payload['data']['amount'])->toBe(100000)
        ->and(WebhookPayload::make('brand_new.thing')['data']['resource'])->toBe('brand_new');
});

it('signs a payload the way PayRex does', function () {
    $payload = json_encode(WebhookPayload::make('payment_intent.succeeded'));

    WebhookSignature::verifyHeader($payload, WebhookPayload::signature($payload, 'whsk_secret'), 'whsk_secret');
    WebhookSignature::verifyHeader($payload, WebhookPayload::signature($payload, 'whsk_secret', live: true), 'whsk_secret');

    expect(WebhookPayload::signature($payload, 'whsk_secret', 1700000000))
        ->toBe('t=1700000000,te='.hash_hmac('sha256', "1700000000.{$payload}", 'whsk_secret').',li=');
});

it('keeps the amounts of an event in step with an overridden amount', function () {
    $succeeded = WebhookPayload::make('payment_intent.succeeded', ['amount' => 5000]);
    $refunded = WebhookPayload::make('payment.refunded', ['amount' => 7500]);
    $explicit = WebhookPayload::make('payment_intent.succeeded', ['amount' => 5000, 'amount_received' => 100]);

    expect($succeeded['data']['amount_received'])->toBe(5000)
        ->and($refunded['data']['amount_refunded'])->toBe(7500)
        ->and($explicit['data']['amount_received'])->toBe(100);
});

it('builds the typed event of a webhook from its event class', function () {
    $event = WebhookPayload::event(PaymentIntentSucceeded::class, ['amount' => 5000, 'metadata' => ['order_id' => '7']]);

    expect($event)->toBeInstanceOf(PaymentIntentSucceeded::class)
        ->and($event->eventType())->toBe(WebhookEventType::PaymentIntentSucceeded)
        ->and($event->id())->toStartWith('evt_test_')
        ->and($event->data())->toBeInstanceOf(PaymentIntent::class)
        ->and($event->data()->amount)->toBe(5000)
        ->and($event->data()->amountReceived)->toBe(5000)
        ->and($event->data()->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and($event->data()->metadata)->toBe(['order_id' => '7']);
});

it('builds the event of every webhook type from its class', function (WebhookEventType $type) {
    $event = WebhookPayload::event($type->eventClass());

    expect($event)->toBeInstanceOf($type->eventClass())
        ->and($event->eventType())->toBe($type);
})->with(WebhookEventType::cases());

it('refuses to build WebhookReceived, which has no webhook type of its own', function () {
    WebhookPayload::event(WebhookReceived::class);
})->throws(InvalidArgumentException::class, 'is not the event of a PayRex webhook type. For WebhookReceived, use new WebhookReceived(WebhookPayload::make($type)).');

it('merges the given data into nested objects', function () {
    $customer = WebhookPayload::event(PaymentIntentSucceeded::class, ['customer' => ['name' => 'Maria Clara']])->data()->customer;

    expect($customer?->name)->toBe('Maria Clara')
        ->and($customer?->id)->toStartWith('cus_test_');
});

it('gives a resource with an ID of its own a client secret that belongs to it', function () {
    $paymentIntent = WebhookPayload::event(PaymentIntentSucceeded::class, ['id' => 'pi_custom_99'])->data();

    expect($paymentIntent->clientSecret)->toStartWith('pi_custom_99_secret_');
});

it('cancels the payment intent of an expired checkout session', function () {
    expect(WebhookPayload::make('checkout_session.expired')['data']['payment_intent']['status'])->toBe('canceled');
});

it('gives the sample resource the state PayRex has it in when it sends the event', function (string $type, array $expected) {
    $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'UTC'));

    $data = WebhookPayload::make($type, ['amount' => 5000])['data'];
    $actual = Arr::only($data, array_keys($expected));

    expect($actual)->toEqual($expected);
})->with([
    ['payment_intent.succeeded', ['status' => 'succeeded', 'amount_received' => 5000, 'capture_before_at' => null]],
    ['payment_intent.amount_capturable', ['status' => 'awaiting_capture', 'amount_capturable' => 5000, 'capture_before_at' => 1782129600]],
    ['payment.refunded', ['refunded' => true, 'amount_refunded' => 5000]],
    ['setup_intent.succeeded', ['status' => 'succeeded']],
    ['checkout_session.expired', ['status' => 'expired', 'expires_at' => 1781521200]],
    ['payout.created', ['status' => 'pending']],
    ['payout.deposited', ['status' => 'successful']],
    ['billing_statement.updated', ['status' => 'draft', 'due_at' => 0, 'finalized_at' => 0, 'billing_statement_number' => 'QTC86RKZ-0001', 'payment_intent' => null]],
    ['billing_statement.deleted', ['status' => 'draft', 'due_at' => 0, 'finalized_at' => 0, 'billing_statement_number' => 'QTC86RKZ-0001', 'payment_intent' => null]],
    ['billing_statement.finalized', ['status' => 'open', 'due_at' => 1781956800]],
    ['billing_statement.sent', ['status' => 'open', 'due_at' => 1781956800]],
    ['billing_statement.will_be_due', ['status' => 'open', 'due_at' => 1781956800]],
    ['billing_statement.overdue', ['status' => 'open', 'due_at' => 1781092800]],
    ['billing_statement.voided', ['status' => 'void']],
    ['billing_statement.marked_uncollectible', ['status' => 'uncollectible']],
    ['billing_statement.paid', ['status' => 'paid']],
]);

it('gives a succeeded setup intent the payment method it saved', function () {
    expect(WebhookPayload::make('setup_intent.succeeded')['data']['payment_method_id'])->toStartWith('pm_test_');
});

it('gives a succeeded payment intent the payment and the payment method that paid it', function () {
    $intent = WebhookPayload::event(PaymentIntentSucceeded::class, ['id' => 'pi_42', 'amount' => 77700])->data();

    expect($intent->latestPaymentId)->toBe('pay_42')
        ->and($intent->latestPayment?->status)->toBe(PaymentStatus::Paid)
        ->and($intent->latestPayment?->amount)->toBe(77700)
        ->and($intent->latestPayment?->paymentIntentId)->toBe('pi_42')
        ->and($intent->paymentMethodId)->toBe('pm_42')
        ->and(WebhookPayload::event(PaymentIntentSucceeded::class)->data()->latestPaymentId)->toStartWith('pay_test_');
});

it('gives a succeeded payment intent a payment with the fields PayRex sends', function () {
    $recorded = loadFixture('webhooks/payment_intent.succeeded.json')['data']['latest_payment'];
    $sample = WebhookPayload::make('payment_intent.succeeded')['data']['latest_payment'];

    expect(array_keys(Arr::dot($sample)))->toEqualCanonicalizing(array_keys(Arr::dot($recorded)));
});

it('lets the given data replace the payment of a succeeded payment intent', function (mixed $latestPayment, ?string $paymentId) {
    $data = WebhookPayload::event(PaymentIntentSucceeded::class, ['latest_payment' => $latestPayment])->data();

    expect($data->latestPaymentId)->toBe($paymentId);
})->with([
    'another ID' => [['id' => 'pay_custom'], 'pay_custom'],
    'a bare ID' => ['pay_custom', 'pay_custom'],
    'no payment' => [null, null],
]);

it('gives the payment intent of a paid billing statement the bare ID of its payment', function () {
    $statement = BillingStatement::from(WebhookPayload::make('billing_statement.paid')['data']);

    expect($statement->paymentIntent?->latestPaymentId)->toStartWith('pay_test_')
        ->and($statement->paymentIntent?->latestPayment)->toBeNull();
});
