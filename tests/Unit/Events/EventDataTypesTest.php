<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;

it('declares the data type of every event class', function (string $class, string $dataClass) {
    expect((string) (new ReflectionClass($class))->getDocComment())->toContain("@extends PayrexEvent<{$dataClass}>");
})->with(function () {
    $expected = [
        'PaymentIntent' => ['payment_intent.succeeded', 'payment_intent.amount_capturable'],
        'Payment' => ['payment.refunded'],
        'SetupIntent' => ['setup_intent.succeeded'],
        'CheckoutSession' => ['checkout_session.expired'],
        'Payout' => ['payout.created', 'payout.deposited'],
        'Refund' => ['refund.created', 'refund.updated'],
        'PayrexObject' => ['cash_balance.funds_available'],
    ];

    $rows = [[WebhookReceived::class, 'PayrexObject']];

    foreach (WebhookEventType::cases() as $case) {
        $dataClass = match (true) {
            str_starts_with($case->value, 'billing_statement_line_item.') => 'BillingStatementLineItem',
            str_starts_with($case->value, 'billing_statement.') => 'BillingStatement',
            default => array_key_first(array_filter($expected, fn (array $types) => in_array($case->value, $types, true))),
        };

        $rows[] = [$case->eventClass(), $dataClass];
    }

    return $rows;
});

it('maps every event type to a distinct event class', function () {
    $classes = array_map(fn (WebhookEventType $case) => $case->eventClass(), WebhookEventType::cases());

    expect($classes)->toHaveCount(23)->and(array_unique($classes))->toHaveCount(23);
});

it('hydrates the declared data type when the payload data has no resource key', function (WebhookEventType $type) {
    $eventClass = $type->eventClass();
    preg_match('/@extends PayrexEvent<(\w+)>/', (string) (new ReflectionClass($eventClass))->getDocComment(), $matches);

    $data = (new $eventClass(['type' => $type->value, 'data' => ['id' => 'res_1']]))->data();

    expect(class_basename($data))->toBe($matches[1]);
})->with(WebhookEventType::cases());

it('hydrates the type the event names when the payload data names a resource this package does not know', function () {
    $event = new PaymentIntentSucceeded(['type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_1', 'resource' => 'payment_intent_v2', 'amount' => 500]]);

    expect($event->data())->toBeInstanceOf(PaymentIntent::class)
        ->and($event->data()->amount)->toBe(500);
});

it('hydrates the resource the payload data names when it knows it', function () {
    $event = new WebhookReceived(['type' => 'payment_intent.succeeded', 'data' => ['id' => 're_1', 'resource' => 'refund']]);

    expect($event->data())->toBeInstanceOf(Refund::class);
});

it('hydrates the declared data type when the payload has neither a type nor a resource', function (WebhookEventType $type) {
    $eventClass = $type->eventClass();
    preg_match('/@extends PayrexEvent<(\w+)>/', (string) (new ReflectionClass($eventClass))->getDocComment(), $matches);

    $data = (new $eventClass(['data' => ['id' => 'res_1']]))->data();

    expect(class_basename($data))->toBe($matches[1]);
})->with(WebhookEventType::cases());

it('hydrates the declared data type when the payload names a type this package does not know', function () {
    $event = new PaymentIntentSucceeded(['type' => 'payment_intent_v2.succeeded', 'data' => ['id' => 'pi_1', 'amount' => 500]]);

    expect($event->data())->toBeInstanceOf(PaymentIntent::class)
        ->and($event->data()->amount)->toBe(500);
});
