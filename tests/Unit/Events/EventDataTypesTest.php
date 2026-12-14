<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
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
