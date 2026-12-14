<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Enums\PayoutStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayoutCreated;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;

it('exposes the created payout', function () {
    $event = PayrexEvent::constructFrom(loadFixture('webhooks/payout.created.json'));

    expect($event)->toBeInstanceOf(PayoutCreated::class)
        ->and($event->data())->toBeInstanceOf(Payout::class)
        ->and($event->data()->status)->toBe(PayoutStatus::Pending)
        ->and($event->data()->destination?->bankName)->toBe('My Test Bank')
        ->and($event->eventType())->toBe(WebhookEventType::PayoutCreated)
        ->and($event->previousAttributes())->toBe([]);
});
