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
        ->and($request->hasParams(['amount' => 10001]))->toBeFalse()
        ->and($request->hasParams(['description' => 'Order 1']))->toBeFalse();
});

it('compares values as the text PayRex receives, so a number matches its digits and a boolean its word', function () {
    $request = new RecordedRequest('POST', 'payment_intents', [
        'amount' => 10000,
        'metadata' => ['order_id' => 7, 'gift' => true],
    ]);

    expect($request->hasParams(['amount' => '10000']))->toBeTrue()
        ->and($request->hasParams(['metadata.order_id' => '7']))->toBeTrue()
        ->and($request->hasParams(['metadata.gift' => 'true']))->toBeTrue()
        ->and($request->hasParams(['metadata' => ['order_id' => '7', 'gift' => 'true']]))->toBeTrue()
        ->and($request->hasExactParams(['amount' => '10000', 'metadata' => ['order_id' => '7', 'gift' => true]]))->toBeTrue()
        ->and($request->hasParams(['metadata.gift' => 1]))->toBeFalse()
        ->and($request->hasParams(['metadata.order_id' => '07']))->toBeFalse()
        ->and($request->hasParams(['metadata.order_id' => '7.5']))->toBeFalse();
});

it('compares an amount kept in metadata as text', function () {
    $request = new RecordedRequest('POST', 'payment_intents', ['metadata' => ['amount' => '2999.50', 'unit_price' => 10.5]]);

    expect($request->hasParams(['metadata.amount' => '2999.50', 'metadata.unit_price' => 10.5]))->toBeTrue()
        ->and($request->hasParams(['metadata.amount' => '2999.51']))->toBeFalse()
        ->and($request->hasParams(['metadata.amount' => null]))->toBeFalse();
});

it('refuses an expected amount in pesos, which no request can carry', function () {
    (new RecordedRequest('POST', 'refunds', ['amount' => 5000]))->hasParams(['amount' => 50.0]);
})->throws(InvalidArgumentException::class, 'Send (int) round($pesos * 100) for an amount in pesos');

it('takes an empty group of fields as a parameter that was not sent', function () {
    $request = new RecordedRequest('POST', 'customers', ['name' => 'Juan', 'metadata' => ['tier' => 'gold']]);

    expect($request->hasParams(['billing_details' => []]))->toBeTrue()
        ->and($request->hasParams(['metadata' => []]))->toBeFalse()
        ->and($request->hasExactParams(['name' => 'Juan', 'metadata' => ['tier' => 'gold'], 'billing_details' => []]))->toBeTrue();
});

it('compares a filtered list as the list it is sent as, and metadata with its keys', function () {
    $request = new RecordedRequest('POST', 'checkout_sessions', [
        'payment_methods' => ['card', 'gcash'],
        'metadata' => [3 => 'x', 7 => 'y'],
    ]);

    expect($request->hasParams(['payment_methods' => [1 => 'card', 2 => 'gcash']]))->toBeTrue()
        ->and($request->hasParams(['payment_methods.1' => 'gcash']))->toBeTrue()
        ->and($request->hasParams(['metadata' => [3 => 'x', 7 => 'y']]))->toBeTrue()
        ->and($request->hasParams(['metadata' => ['x', 'y']]))->toBeFalse()
        ->and($request->hasExactParams(['payment_methods' => [5 => 'card', 6 => 'gcash'], 'metadata' => [3 => 'x', 7 => 'y']]))->toBeTrue();
});

it('does not match a list that was sent against an expected scalar', function () {
    $request = new RecordedRequest('POST', 'payment_intents', ['payment_methods' => ['card']]);

    expect($request->hasParams(['payment_methods' => 'card']))->toBeFalse()
        ->and($request->hasExactParams(['payment_methods' => 'card']))->toBeFalse();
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
        ->and($request->hasExactParams([...$sent, 'amount' => 10001]))->toBeFalse()
        ->and($request->hasExactParams([...$sent, 'metadata' => ['order_id' => '1']]))->toBeFalse()
        ->and($request->hasExactParams(['amount' => 10000, 'payment_methods' => ['card', 'gcash'], 'metadata.order_id' => '1']))->toBeFalse();
});

it('matches no parameters only when none were sent', function () {
    expect((new RecordedRequest('POST', 'payment_intents/pi_1/cancel'))->hasExactParams([]))->toBeTrue()
        ->and((new RecordedRequest('POST', 'payment_intents/pi_1/capture', ['amount' => 5000]))->hasExactParams([]))->toBeFalse();
});

it('records the secret key of a copy made by withSecretKey()', function () {
    expect((new RecordedRequest('GET', 'customers'))->secretKey())->toBeNull()
        ->and((new RecordedRequest('GET', 'customers', [], 'sk_test_tenant'))->secretKey())->toBe('sk_test_tenant');
});

it('does not match an expected list against a single value that was sent', function () {
    $request = new RecordedRequest('POST', 'payment_intents', ['payment_methods' => 'card']);

    expect($request->hasParams(['payment_methods' => ['card']]))->toBeFalse();
});

it('refuses to remove a parameter', function () {
    $request = new RecordedRequest('POST', 'payment_intents', ['amount' => 10000]);

    expect(function () use ($request): void {
        unset($request['amount']);
    })->toThrow(LogicException::class, 'Recorded requests are immutable.');
});
