<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentRefunded;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;

it('exposes the refunded payment and the event envelope', function () {
    $event = PayrexEvent::constructFrom(loadFixture('webhooks/payment.refunded.json'));

    expect($event)->toBeInstanceOf(PaymentRefunded::class)
        ->and($event->data())->toBeInstanceOf(Payment::class)
        ->and($event->data()->refunded)->toBeTrue()
        ->and($event->data()->amountRefunded)->toBe(149900)
        ->and($event->eventType())->toBe(WebhookEventType::PaymentRefunded)
        ->and($event->id())->toBe('evt_xxxxx')
        ->and($event->previousAttributes())->toBe(['amount_refunded' => 0, 'refunded' => false])
        ->and($event->createdAt()?->getTimestamp())->toBe(1780482240)
        ->and($event->isLiveMode())->toBeFalse();
});
