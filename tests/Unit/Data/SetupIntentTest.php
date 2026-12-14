<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;

it('is resolved from its resource type', function () {
    expect(PayrexObject::constructFrom(loadFixture('setup_intent/created.json')))->toBeInstanceOf(SetupIntent::class);
});

it('hydrates a succeeded setup intent with its saved payment method', function () {
    $intent = SetupIntent::from(['id' => 'si_1', 'status' => 'succeeded', 'payment_method_id' => 'pm_1', 'usage' => 'something_new']);

    expect($intent->status)->toBe(SetupIntentStatus::Succeeded)
        ->and($intent->paymentMethodId)->toBe('pm_1')
        ->and($intent->usage)->toBeNull()
        ->and($intent->paymentMethods)->toBe([]);
});
