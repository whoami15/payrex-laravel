<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Events\BillingStatementCreated;
use LegionHQ\LaravelPayrex\Events\PaymentIntentAmountCapturable;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;

it('returns null for eventType when type is missing', function () {
    $event = new PaymentIntentSucceeded([]);

    expect($event->eventType())->toBeNull();
});

it('returns null for eventType when type is unknown', function () {
    $event = new PaymentIntentSucceeded(['type' => 'unknown.event']);

    expect($event->eventType())->toBeNull();
});

it('resolves known event types to their correct event class via constructFrom', function () {
    $succeeded = PayrexEvent::constructFrom(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent']]);
    $capturable = PayrexEvent::constructFrom(['type' => 'payment_intent.amount_capturable', 'data' => ['id' => 'pi_2', 'resource' => 'payment_intent']]);
    $billing = PayrexEvent::constructFrom(['type' => 'billing_statement.created', 'data' => ['id' => 'bstm_1', 'resource' => 'billing_statement']]);

    expect($succeeded)->toBeInstanceOf(PaymentIntentSucceeded::class)
        ->and($capturable)->toBeInstanceOf(PaymentIntentAmountCapturable::class)
        ->and($billing)->toBeInstanceOf(BillingStatementCreated::class);
});

it('falls back to WebhookReceived for unknown event types via constructFrom', function () {
    $unknown = PayrexEvent::constructFrom(['type' => 'unknown.event', 'data' => ['id' => 'x_1', 'resource' => 'unknown']]);
    $empty = PayrexEvent::constructFrom(['type' => '', 'data' => ['id' => 'x_2', 'resource' => 'unknown']]);

    expect($unknown)->toBeInstanceOf(WebhookReceived::class)
        ->and($empty)->toBeInstanceOf(WebhookReceived::class);
});

it('throws when data is missing from payload', function () {
    $event = new PaymentIntentSucceeded(['type' => 'payment_intent.succeeded']);

    $event->data();
})->throws(UnexpectedResponseException::class, 'Webhook payload is missing the expected "data" structure.');

it('throws when data is empty from payload', function () {
    $event = new PaymentIntentSucceeded([
        'type' => 'payment_intent.succeeded',
        'data' => [],
    ]);

    $event->data();
})->throws(UnexpectedResponseException::class, 'Webhook payload is missing the expected "data" structure.');

it('throws when data is not an array', function () {
    $event = new PaymentIntentSucceeded([
        'type' => 'payment_intent.succeeded',
        'data' => 'not-an-array',
    ]);

    $event->data();
})->throws(UnexpectedResponseException::class, 'Webhook payload is missing the expected "data" structure.');

it('throws when data is not a resource with an ID', function () {
    $payload = [
        'type' => 'payment_intent.succeeded',
        'data' => ['resource' => 'payment_intent', 'amount' => 10000],
    ];

    expect(fn () => (new PaymentIntentSucceeded($payload))->data())
        ->toThrow(function (UnexpectedResponseException $exception) use ($payload) {
            expect($exception->getMessage())->toBe('Webhook payload is missing the expected "data" structure.')
                ->and($exception->body)->toBe($payload)
                ->and($exception->getPrevious())->toBeInstanceOf(InvalidArgumentException::class);
        });
});

it('returns safe defaults when envelope fields are missing or malformed', function () {
    $event = new WebhookReceived(['previous_attributes' => 'nope', 'created_at' => 0]);

    expect($event->id())->toBeNull()
        ->and($event->previousAttributes())->toBe([])
        ->and($event->createdAt())->toBeNull();
});

it('reads the event time from an integer, a whole float or an integer string', function (int|float|string $createdAt) {
    $event = new WebhookReceived(['created_at' => $createdAt]);

    expect($event->createdAt()?->getTimestamp())->toBe(1780482240)
        ->and($event->createdAt()?->getTimezone()->getName())->toBe('UTC');
})->with([
    'integer' => 1780482240,
    'whole float' => 1780482240.0,
    'integer string' => '1780482240',
]);

it('has no event time for a value that is not a whole positive timestamp', function (int|float|string|null $createdAt) {
    $event = new WebhookReceived(['created_at' => $createdAt]);

    expect($event->createdAt())->toBeNull();
})->with([
    'fraction' => 1780482240.5,
    'text' => 'yesterday',
    'negative' => -1,
    'too large a float' => 1.0e19,
    'not a number' => NAN,
    'null' => null,
]);

it('reads the mode of an event from livemode', function (array $payload, bool $isLiveMode, bool $isTestMode) {
    $event = new PaymentIntentSucceeded($payload);

    expect($event->isLiveMode())->toBe($isLiveMode)
        ->and($event->isTestMode())->toBe($isTestMode);
})->with([
    'live' => [['livemode' => true], true, false],
    'test' => [['livemode' => false], false, true],
    'unknown' => [[], false, false],
]);

it('trims the event ID and takes a blank one as missing', function () {
    expect((new PaymentIntentSucceeded(['id' => ' evt_1 ']))->id())->toBe('evt_1')
        ->and((new PaymentIntentSucceeded(['id' => '   ']))->id())->toBeNull();
});

it('gives the values from before the event', function () {
    $event = new PaymentIntentSucceeded(['previous_attributes' => ['status' => 'processing']]);

    expect($event->previousAttributes())->toBe(['status' => 'processing']);
});

it('gives the data object its event class declares, whatever resource name PayRex sends', function () {
    $event = new PaymentIntentSucceeded(['data' => ['id' => 'pi_1', 'resource' => 'customer']]);

    expect($event->data())->toBeInstanceOf(PaymentIntent::class);
});

it('accepts a webhook payload that has a type and data, and refuses anything else', function (mixed $payload, bool $valid) {
    expect(PayrexEvent::isValidWebhookPayload($payload))->toBe($valid);
})->with([
    'type and data' => [['type' => 'refund.created', 'data' => ['id' => 're_1']], true],
    'type only' => [['type' => 'refund.created'], false],
    'type and empty data' => [['type' => 'refund.created', 'data' => []], true],
    'data only' => [['data' => ['id' => 're_1']], false],
    'neither' => [['id' => 'evt_1'], false],
    'type that is not text' => [['type' => 5, 'data' => ['id' => 're_1']], false],
    'data that is text' => [['type' => 'refund.created', 'data' => 're_1'], false],
    'empty' => [[], false],
    'list' => [[['type' => 'refund.created']], false],
    'text' => ['refund.created', false],
]);
