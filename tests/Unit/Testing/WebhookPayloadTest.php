<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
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

it('deep-merges nested overrides, refreshes deadlines, clears capture_before_at, and syncs overridden IDs', function () {
    $succeeded = PayrexEvent::constructFrom(WebhookPayload::make('payment_intent.succeeded', [
        'id' => 'pi_custom_99',
        'customer' => ['name' => 'Maria Clara'],
    ]));
    $intent = $succeeded->data();

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->id)->toBe('pi_custom_99')
        ->and($intent->clientSecret)->toStartWith('pi_custom_99_secret_')
        ->and($intent->captureBeforeAt)->toBeNull()
        ->and($intent->customer?->name)->toBe('Maria Clara')
        ->and($intent->customer?->id)->toStartWith('cus_test_');

    $expired = WebhookPayload::make('checkout_session.expired');
    expect(json_encode($expired))->not->toContain('cs_li_yyyyy')
        ->and($expired['data']['expires_at'])->toBeLessThan(time())
        ->and($expired['data']['payment_intent']['status'])->toBe('canceled');

    $draft = WebhookPayload::make('billing_statement.created');
    expect($draft['data']['status'])->toBe('draft')
        ->and($draft['data']['amount'])->toBe(0)
        ->and($draft['data']['line_items'])->toBe([]);
});
