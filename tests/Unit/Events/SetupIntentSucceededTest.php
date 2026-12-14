<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;

it('exposes the setup intent that saved a payment method', function () {
    $event = PayrexEvent::constructFrom(loadFixture('webhooks/setup_intent.succeeded.json'));

    expect($event)->toBeInstanceOf(SetupIntentSucceeded::class)
        ->and($event->data())->toBeInstanceOf(SetupIntent::class)
        ->and($event->data()->status)->toBe(SetupIntentStatus::Succeeded)
        ->and($event->data()->paymentMethodId)->toBe('pm_xxxxx')
        ->and($event->data()->customerId)->toBe('cus_xxxxx')
        ->and($event->eventType())->toBe(WebhookEventType::SetupIntentSucceeded)
        ->and($event->previousAttributes())->toBe(['status' => 'awaiting_action']);
});
