<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\PaymentOrigin;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;

it('hydrates all properties from fixture', function () {
    $data = loadFixture('payment/retrieved.json');
    $payment = Payment::from($data);

    expect($payment->id)->toBe('pay_xxxxx')
        ->and($payment->resource)->toBe('payment')
        ->and($payment->amount)->toBe(4569600)
        ->and($payment->amountRefunded)->toBe(0)
        ->and($payment->billing?->toArray())->toBe([
            'name' => 'Juan Dela Cruz',
            'email' => 'juan@email.com',
            'phone' => null,
            'address' => [
                'line1' => '123453',
                'line2' => null,
                'city' => 'Pasay',
                'state' => 'Metro Manila',
                'postal_code' => '1829',
                'country' => 'PH',
            ],
        ])
        ->and($payment->currency)->toBe('PHP')
        ->and($payment->description)->toBeNull()
        ->and($payment->fee)->toBe(2500)
        ->and($payment->netAmount)->toBe(4549257)
        ->and($payment->paymentIntentId)->toBe('pi_xxxxx')
        ->and($payment->paymentMethod?->toArray())->toBe(['type' => 'card', 'card' => ['first6' => '511111', 'last4' => '1111', 'brand' => 'visa']])
        ->and($payment->customer)->toBeNull()
        ->and($payment->pageSession)->toBe([])
        ->and($payment->refunded)->toBeFalse()
        ->and($payment->livemode)->toBeFalse()
        ->and($payment->metadata)->toBe([]);
});

it('casts status to PaymentStatus enum', function () {
    $payment = Payment::from(['id' => 'pay_1', 'resource' => 'payment', 'status' => 'paid']);

    expect($payment->status)->toBe(PaymentStatus::Paid);
});

it('casts failed status to PaymentStatus enum', function () {
    $payment = Payment::from(['id' => 'pay_1', 'resource' => 'payment', 'status' => 'failed']);

    expect($payment->status)->toBe(PaymentStatus::Failed);
});

it('returns null for unknown status values', function () {
    $payment = Payment::from(['id' => 'pay_1', 'resource' => 'payment', 'status' => 'nonexistent_status']);

    expect($payment->status)->toBeNull();
});

it('hydrates customer as Customer when expanded', function () {
    $payment = Payment::from([
        'id' => 'pay_1',
        'resource' => 'payment',
        'customer' => ['id' => 'cus_1', 'resource' => 'customer', 'name' => 'Juan'],
    ]);

    /** @var Customer $customer */
    $customer = $payment->customer;

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->id)->toBe('cus_1');
});

it('hydrates customer as string ID when not expanded', function () {
    $payment = Payment::from([
        'id' => 'pay_1',
        'resource' => 'payment',
        'customer' => 'cus_1',
    ]);

    expect($payment->customer)->toBeNull()
        ->and($payment->customerId)->toBe('cus_1');
});

it('hydrates a real paid payment', function () {
    $payment = Payment::from(loadFixture('payment/paid.json'));

    expect($payment->amount)->toBe(149900)
        ->and($payment->netAmount)->toBe(149900)
        ->and($payment->status)->toBe(PaymentStatus::Paid)
        ->and($payment->origin)->toBe(PaymentOrigin::Api)
        ->and($payment->refunded)->toBeFalse()
        ->and($payment->billing)->toBeInstanceOf(BillingDetails::class)
        ->and($payment->billing->address?->city)->toBe('Makati')
        ->and($payment->paymentMethod?->type)->toBe(PaymentMethodType::Card)
        ->and($payment->paymentMethod['card']['last4'])->toBe('4242')
        ->and($payment->customer)->toBeInstanceOf(Customer::class)
        ->and($payment->customer->createdAt)->toBeNull()
        ->and($payment->customerId)->toBe('cus_xxxxx')
        ->and($payment->pageSession)->toBe([])
        ->and($payment->createdAt?->getTimestamp())->toBe(1774340541);
});

it('keeps the page session as an array', function () {
    $payment = Payment::from(['id' => 'pay_1', 'page_session' => ['custom_fields' => [['id' => 'cf_1', 'name' => 'Size', 'value' => 'M']]]]);

    expect($payment->pageSession)->toBe(['custom_fields' => [['id' => 'cf_1', 'name' => 'Size', 'value' => 'M']]])
        ->and(Payment::from(['id' => 'pay_2', 'page_session' => null])->pageSession)->toBe([]);
});

it('has nothing left to refund when more was refunded than paid', function () {
    $payment = Payment::from(['id' => 'pay_1', 'status' => 'paid', 'amount' => 5000, 'amount_refunded' => 6000]);

    expect($payment->refundableAmount())->toBe(0)
        ->and($payment->isFullyRefunded())->toBeTrue();
});
