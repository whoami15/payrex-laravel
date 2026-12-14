<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\PaymentOrigin;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;

it('lists the payment method types', function () {
    expect(array_column(PaymentMethodType::cases(), 'value'))
        ->toBe(['card', 'gcash', 'maya', 'billease', 'qrph', 'bdo_installment', 'shopeepay']);
});

it('lists the payment origins', function () {
    expect(array_column(PaymentOrigin::cases(), 'value'))
        ->toBe(['api', 'billing_statement', 'qrph_standee', 'pages', 'shopify']);
});

it('no longer ships the PaymentMethod enum', function () {
    expect(enum_exists('LegionHQ\LaravelPayrex\Enums\PaymentMethod'))->toBeFalse();
});

it('lists the setup intent statuses and usages', function () {
    expect(array_column(SetupIntentStatus::cases(), 'value'))
        ->toBe(['awaiting_payment_method', 'awaiting_action', 'awaiting_next_action', 'processing', 'succeeded', 'canceled'])
        ->and(array_column(SetupIntentUsage::cases(), 'value'))->toBe(['on_session', 'off_session']);
});
