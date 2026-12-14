<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\PayoutDestination;
use LegionHQ\LaravelPayrex\Enums\PayoutStatus;

it('hydrates all properties', function () {
    $payout = Payout::from([
        'id' => 'po_test123',
        'resource' => 'payout',
        'amount' => 500000,
        'net_amount' => 495000,
        'status' => 'successful',
        'destination' => ['account_name' => 'My Company XYZ', 'account_number' => '123123217362122', 'bank_name' => 'BPI'],
        'livemode' => false,
    ]);

    expect($payout->id)->toBe('po_test123')
        ->and($payout->resource)->toBe('payout')
        ->and($payout->amount)->toBe(500000)
        ->and($payout->netAmount)->toBe(495000)
        ->and($payout->destination?->toArray())->toBe(['account_name' => 'My Company XYZ', 'account_number' => '123123217362122', 'bank_name' => 'BPI'])
        ->and($payout->livemode)->toBeFalse();
});

it('casts status to PayoutStatus enum', function () {
    expect((Payout::from(['id' => 'po_1', 'resource' => 'payout', 'status' => 'pending']))->status)->toBe(PayoutStatus::Pending)
        ->and((Payout::from(['id' => 'po_2', 'resource' => 'payout', 'status' => 'in_transit']))->status)->toBe(PayoutStatus::InTransit)
        ->and((Payout::from(['id' => 'po_3', 'resource' => 'payout', 'status' => 'failed']))->status)->toBe(PayoutStatus::Failed)
        ->and((Payout::from(['id' => 'po_4', 'resource' => 'payout', 'status' => 'successful']))->status)->toBe(PayoutStatus::Successful);
});

it('returns null for unknown status values', function () {
    $payout = Payout::from(['id' => 'po_1', 'resource' => 'payout', 'status' => 'nonexistent']);

    expect($payout->status)->toBeNull();
});

it('types the payout destination', function () {
    $payout = Payout::from(['id' => 'po_1', 'status' => 'successful', 'destination' => ['account_name' => 'My Company XYZ', 'account_number' => '123', 'bank_name' => 'My Test Bank']]);

    expect($payout->status)->toBe(PayoutStatus::Successful)
        ->and($payout->destination)->toBeInstanceOf(PayoutDestination::class)
        ->and($payout->destination->bankName)->toBe('My Test Bank');
});
