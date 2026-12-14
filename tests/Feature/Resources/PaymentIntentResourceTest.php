<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;

it('creates a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->create(
        amount: 10000,
        currency: 'PHP',
        paymentMethods: ['card', 'gcash'],
    );

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->resource)->toBe('payment_intent')
        ->and($result->amount)->toBe(10000)
        ->and($result->amountReceived)->toBe(0)
        ->and($result->amountCapturable)->toBe(0)
        ->and($result->currency)->toBe('PHP')
        ->and($result->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod)
        ->and($result->paymentMethods)->toBe(['card', 'gcash'])
        ->and($result->description)->toBe('')
        ->and($result->statementDescriptor)->toBeNull()
        ->and($result->metadata)->toBe([])
        ->and($result->lastPaymentError)->toBeNull()
        ->and($result->latestPayment)->toBeNull()
        ->and($result->nextAction?->toArray())->toBe(['type' => 'redirect', 'redirect_url' => 'https://my-application/redirect'])
        ->and($result->paymentMethodId)->toBeNull()
        ->and($result->returnUrl)->toBeNull()
        ->and($result->captureBeforeAt?->getTimestamp())->toBe(1700407880)
        ->and($result->customer)->toBeNull()
        ->and($result->clientSecret)->toBe('pi_xxxxx_secret_xxxxx')
        ->and($result->livemode)->toBeFalse()
        ->and($result['payment_method_options']['card']['capture_type'])->toBe('automatic');

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/payment_intents'
            && $r->method() === 'POST'
            && $r['amount'] === '10000'
            && $r['currency'] === 'PHP';
    });
});

it('creates a payment intent with a customer', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created_with_customer.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->create(
        amount: 10000,
        currency: 'PHP',
        paymentMethods: ['card'],
        customerId: 'cus_xxxxx',
    );

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->amount)->toBe(10000)
        ->and($result->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod)
        ->and($result->customer)->toBeInstanceOf(Customer::class)
        ->and($result->customer->id)->toBe('cus_xxxxx')
        ->and($result->customer->name)->toBe('Test Customer')
        ->and($result->customer->email)->toBe('test@example.com')
        ->and($result->customer->currency)->toBe('PHP');

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/payment_intents'
            && $r->method() === 'POST'
            && $r['customer_id'] === 'cus_xxxxx';
    });
});

it('retrieves a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_xxxxx' => Http::response(loadFixture('payment_intent/retrieved.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->retrieve('pi_xxxxx');

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and($result->amountReceived)->toBe(149900)
        ->and($result->amountCapturable)->toBe(0)
        ->and($result->latestPayment?->card()?->last4)->toBe('4242')
        ->and($result['latest_payment']['id'])->toBe('pay_xxxxx')
        ->and($result->paymentMethodId)->toBe('pm_xxxxx')
        ->and($result->returnUrl)->toBe('https://checkout.payrexhq.com/c/cs_xxxxx_secret_xxxxx')
        ->and($result->nextAction)->toBeNull()
        ->and($result->customer)->toBeNull();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/payment_intents/pi_xxxxx'
        && $r->method() === 'GET'
    );
});

it('cancels a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_xxxxx/cancel' => Http::response(loadFixture('payment_intent/cancelled.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->cancel('pi_xxxxx');

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->status)->toBe(PaymentIntentStatus::Canceled)
        ->and($result->amountReceived)->toBe(0)
        ->and($result->latestPayment)->toBeNull();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/payment_intents/pi_xxxxx/cancel'
        && $r->method() === 'POST'
    );
});

it('captures a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_xxxxx/capture' => Http::response(loadFixture('payment_intent/captured.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->capture('pi_xxxxx', amount: 149900);

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and($result->amountReceived)->toBe(149900)
        ->and($result->amountCapturable)->toBe(0)
        ->and($result->latestPayment)->not->toBeNull()
        ->and($result['latest_payment']['id'])->toBe('pay_xxxxx')
        ->and($result->paymentMethodId)->toBe('pm_xxxxx')
        ->and($result['payment_method_options']['card']['capture_type'])->toBe('manual');

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/payment_intents/pi_xxxxx/capture'
            && $r->method() === 'POST'
            && $r['amount'] === '149900';
    });
});

it('updates a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_xxxxx' => Http::response(loadFixture('payment_intent/updated.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $intent = $client->paymentIntents()->update('pi_xxxxx', amount: 15000, description: 'Order 1001 (updated)');

    expect($intent->amount)->toBe(15000)
        ->and($intent->description)->toBe('Order 1001 (updated)')
        ->and($intent->customerId)->toBe('cus_xxxxx');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/payment_intents/pi_xxxxx'
        && $request->method() === 'PUT'
        && $request['amount'] === '15000'
        && ! isset($request['currency']));
});

it('attaches a saved payment method to a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_xxxxx/attach' => Http::response(loadFixture('payment_intent/attached.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $intent = $client->paymentIntents()->attach('pi_xxxxx', paymentMethodId: 'pm_xxxxx');

    expect($intent->status)->toBe(PaymentIntentStatus::Processing)
        ->and($intent->paymentMethodId)->toBe('pm_xxxxx');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/payment_intents/pi_xxxxx/attach'
        && $request->method() === 'POST'
        && $request['payment_method_id'] === 'pm_xxxxx');
});

it('retrieves the payment intent a client secret belongs to', function () {
    Payrex::fake(['GET payment_intents/pi_1' => ['client_secret' => 'pi_1_secret_abc']]);

    $intent = Payrex::paymentIntents()->retrieveByClientSecret('pi_1_secret_abc');

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->id)->toBe('pi_1');

    Payrex::assertSent('GET payment_intents/pi_1');
});

it('refuses a client secret that does not match the payment intent it names', function () {
    Payrex::fake(['GET payment_intents/pi_1' => ['client_secret' => 'pi_1_secret_abc']]);

    Payrex::paymentIntents()->retrieveByClientSecret('pi_1_secret_guessed');
})->throws(InvalidClientSecretException::class, 'The client secret does not match the PayRex resource it names.');

it('refuses a client secret for a payment intent that does not exist like a mismatched one', function () {
    Payrex::fake(['GET payment_intents/pi_unknown' => PayrexFake::error(404, 'resource_not_found', 'The payment intent does not exist.')]);

    Payrex::paymentIntents()->retrieveByClientSecret('pi_unknown_secret_abc');
})->throws(InvalidClientSecretException::class, 'The client secret does not match the PayRex resource it names.');

it('refuses a client secret when PayRex returns none', function () {
    Payrex::fake(['GET payment_intents/pi_1' => ['client_secret' => null]]);

    Payrex::paymentIntents()->retrieveByClientSecret('pi_1_secret_abc');
})->throws(InvalidClientSecretException::class, 'The client secret does not match the PayRex resource it names.');

it('refuses a value that is not a client secret without sending a request', function (string $value) {
    Payrex::fake();

    expect(fn () => Payrex::paymentIntents()->retrieveByClientSecret($value))
        ->toThrow(InvalidClientSecretException::class, 'The value is not a PayRex client secret.');

    Payrex::assertNothingSent();
})->with([
    'an ID' => 'pi_1',
    'no ID' => '_secret_abc',
    'empty' => '',
    'a parent path as the ID' => '.._secret_abc',
    'a current path as the ID' => '._secret_abc',
]);

it('reports a refused client secret as a PayRex exception', function () {
    expect(InvalidClientSecretException::malformed())->toBeInstanceOf(PayrexException::class);
});

it('rejects cross-resource setup intent client secrets without hitting transport', function () {
    Payrex::fake();

    expect(fn () => Payrex::paymentIntents()->retrieveByClientSecret('si_123_secret_abc'))
        ->toThrow(InvalidClientSecretException::class);

    Payrex::assertNothingSent();
});

it('captures the amount it is given without looking it up', function (Closure $capture) {
    Payrex::fake();

    $capture();

    Payrex::assertSentCount(1);
    Payrex::assertSentExactly('POST payment_intents/pi_1/capture', ['amount' => 1]);
})->with([
    'amount' => [fn () => Payrex::paymentIntents()->capture('pi_1', 1)],
    'params' => [fn () => Payrex::paymentIntents()->capture('pi_1', params: ['amount' => 1])],
]);

it('captures the whole held amount when none is given', function (int $amountCapturable) {
    Payrex::fake(['GET payment_intents/pi_1' => ['amount_capturable' => $amountCapturable]]);

    Payrex::paymentIntents()->capture('pi_1');

    Payrex::assertSentExactly('POST payment_intents/pi_1/capture', ['amount' => $amountCapturable]);
})->with([25000, 1]);

it('refuses to capture a payment intent that holds no amount', function (?int $amountCapturable, array $params) {
    Payrex::fake(['GET payment_intents/pi_1' => ['amount_capturable' => $amountCapturable]]);

    expect(fn () => Payrex::paymentIntents()->capture('pi_1', params: $params))
        ->toThrow(InvalidStateException::class, 'has no capturable amount');
})->with([
    'nothing held' => [0, []],
    'held amount unknown' => [null, []],
    'null amount in params' => [0, ['amount' => null]],
]);

it('refuses to capture an amount of zero', function (Closure $capture) {
    Payrex::fake();

    expect($capture)->toThrow(InvalidArgumentException::class, 'greater than 0');
    Payrex::assertNothingSent();
})->with([
    'amount' => [fn () => Payrex::paymentIntents()->capture('pi_1', 0)],
    'params' => [fn () => Payrex::paymentIntents()->capture('pi_1', params: ['amount' => 0])],
]);
