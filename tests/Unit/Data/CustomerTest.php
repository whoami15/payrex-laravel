<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Customer;

it('hydrates all properties from fixture', function () {
    $data = loadFixture('customer/created.json');
    $customer = Customer::from($data);

    expect($customer->id)->toBe('cus_xxxxx')
        ->and($customer->resource)->toBe('customer')
        ->and($customer->name)->toBe('Juan Dela Cruz')
        ->and($customer->email)->toBe('juan@example.com')
        ->and($customer->currency)->toBe('PHP')
        ->and($customer->billingStatementPrefix)->toBe('A3SXOAW5')
        ->and($customer->nextBillingStatementSequenceNumber)->toBe('1')
        ->and($customer->billing)->toBeNull()
        ->and($customer->livemode)->toBeFalse()
        ->and($customer->metadata)->toBe(['internal_id' => '42']);
});

it('handles missing optional properties gracefully', function () {
    $customer = Customer::from(['id' => 'cus_1', 'resource' => 'customer']);

    expect($customer->name)->toBeNull()
        ->and($customer->email)->toBeNull()
        ->and($customer->currency)->toBeNull()
        ->and($customer->billingStatementPrefix)->toBeNull()
        ->and($customer->billing)->toBeNull();
});

it('coerces the sequence number to a string and types billing', function () {
    $customer = Customer::from(['id' => 'cus_1', 'next_billing_statement_sequence_number' => 7, 'billing' => ['phone' => '09170000000']]);

    expect($customer->nextBillingStatementSequenceNumber)->toBe('7')
        ->and($customer->billing?->phone)->toBe('09170000000');
});
