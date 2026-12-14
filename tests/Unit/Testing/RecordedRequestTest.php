<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;

it('matches by method and path pattern', function () {
    $request = new RecordedRequest('POST', 'payment_intents/pi_1/capture', ['amount' => 5000]);

    expect($request->is('post', 'payment_intents/*/capture'))->toBeTrue()
        ->and($request->is('POST', '/payment_intents/*'))->toBeTrue()
        ->and($request->is('GET', 'payment_intents/*'))->toBeFalse()
        ->and($request->is('POST', 'refunds'))->toBeFalse();
});

it('exposes parameters through read-only array access', function () {
    $request = new RecordedRequest('POST', 'refunds', ['amount' => 5000]);

    expect($request['amount'])->toBe(5000)
        ->and(isset($request['amount']))->toBeTrue()
        ->and($request['missing'])->toBeNull()
        ->and(fn () => $request['amount'] = 1)->toThrow(LogicException::class, 'Recorded requests are immutable.');
});

it('matches a subset of the parameters, by dot path when nested', function () {
    $request = new RecordedRequest('POST', 'payment_intents', [
        'amount' => 10000,
        'payment_methods' => ['card', 'gcash'],
        'metadata' => ['order_id' => '1', 'source' => 'web'],
    ]);

    expect($request->hasParams([]))->toBeTrue()
        ->and($request->hasParams(['amount' => 10000]))->toBeTrue()
        ->and($request->hasParams(['metadata.order_id' => '1']))->toBeTrue()
        ->and($request->hasParams(['metadata' => ['source' => 'web', 'order_id' => '1']]))->toBeTrue()
        ->and($request->hasParams(['metadata' => ['order_id' => '1']]))->toBeFalse()
        ->and($request->hasParams(['payment_methods' => ['gcash', 'card']]))->toBeFalse()
        ->and($request->hasParams(['amount' => '10000']))->toBeFalse()
        ->and($request->hasParams(['description' => 'Order 1']))->toBeFalse();
});

it('compares enums and dates the way they are sent', function () {
    $request = new RecordedRequest('POST', 'checkout_sessions', [
        'payment_methods' => ['card'],
        'expires_at' => 1800000000,
    ]);

    expect($request->hasParams([
        'payment_methods' => [PaymentMethodType::Card],
        'expires_at' => new DateTimeImmutable('@1800000000'),
    ]))->toBeTrue();
});

it('treats a null expectation as a parameter that was not sent', function () {
    $request = new RecordedRequest('PUT', 'payment_intents/pi_1', ['description' => 'Changed']);

    expect($request->hasParams(['amount' => null]))->toBeTrue()
        ->and($request->hasParams(['description' => null]))->toBeFalse();
});

it('matches exactly the parameters that were sent, and no others', function () {
    $request = new RecordedRequest('POST', 'payment_intents', [
        'amount' => 10000,
        'payment_methods' => ['card', 'gcash'],
        'metadata' => ['order_id' => '1', 'source' => 'web'],
    ]);
    $sent = [
        'metadata' => ['source' => 'web', 'order_id' => '1'],
        'payment_methods' => [PaymentMethodType::Card, PaymentMethodType::GCash],
        'amount' => 10000,
    ];

    expect($request->hasExactParams($sent))->toBeTrue()
        ->and($request->hasExactParams([...$sent, 'description' => null]))->toBeTrue()
        ->and($request->hasExactParams([...$sent, 'description' => 'Order 1']))->toBeFalse()
        ->and($request->hasExactParams(['amount' => 10000, 'payment_methods' => ['card', 'gcash']]))->toBeFalse()
        ->and($request->hasExactParams([...$sent, 'payment_methods' => ['gcash', 'card']]))->toBeFalse()
        ->and($request->hasExactParams([...$sent, 'amount' => '10000']))->toBeFalse()
        ->and($request->hasExactParams([...$sent, 'metadata' => ['order_id' => '1']]))->toBeFalse()
        ->and($request->hasExactParams(['amount' => 10000, 'payment_methods' => ['card', 'gcash'], 'metadata.order_id' => '1']))->toBeFalse();
});

it('matches no parameters only when none were sent', function () {
    expect((new RecordedRequest('POST', 'payment_intents/pi_1/cancel'))->hasExactParams([]))->toBeTrue()
        ->and((new RecordedRequest('POST', 'payment_intents/pi_1/capture', ['amount' => 5000]))->hasExactParams([]))->toBeFalse();
});

it('records the secret key of a copy made by withSecretKey()', function () {
    expect((new RecordedRequest('GET', 'customers'))->secretKey)->toBeNull()
        ->and((new RecordedRequest('GET', 'customers', [], 'sk_test_tenant'))->secretKey)->toBe('sk_test_tenant');
});
