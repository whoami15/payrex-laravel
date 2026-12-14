<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;

it('creates a setup intent', function () {
    Http::fake(['https://api.payrexhq.com/setup_intents' => Http::response(loadFixture('setup_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $intent = $client->setupIntents()->create(
        customerId: 'cus_xxxxx',
        paymentMethods: [PaymentMethodType::GCash, PaymentMethodType::Maya],
        usage: SetupIntentUsage::OffSession,
    );

    expect($intent)->toBeInstanceOf(SetupIntent::class)
        ->and($intent->id)->toBe('si_xxxxx')
        ->and($intent->status)->toBe(SetupIntentStatus::AwaitingPaymentMethod)
        ->and($intent->usage)->toBe(SetupIntentUsage::OffSession)
        ->and($intent->paymentMethods)->toBe(['gcash', 'maya'])
        ->and($intent->clientSecret)->toBe('si_xxxxx_secret_xxxxx')
        ->and($intent->customer?->email)->toBe('juan@example.com')
        ->and($intent->customerId)->toBe('cus_xxxxx')
        ->and($intent->paymentMethodId)->toBeNull()
        ->and($intent->nextAction)->toBeNull()
        ->and($intent->description)->toBe('Save for later')
        ->and($intent->metadata)->toBe(['plan' => 'pro']);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/setup_intents'
        && $request->method() === 'POST'
        && $request['customer_id'] === 'cus_xxxxx'
        && $request['payment_methods'] === ['gcash', 'maya']
        && $request['usage'] === 'off_session'
        && ! isset($request['currency']));
});

it('retrieves a setup intent', function () {
    Http::fake(['https://api.payrexhq.com/setup_intents/si_xxxxx' => Http::response(loadFixture('setup_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->setupIntents()->retrieve('si_xxxxx')->id)->toBe('si_xxxxx');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/setup_intents/si_xxxxx'
        && $request->method() === 'GET');
});

it('cancels a setup intent', function () {
    Http::fake(['https://api.payrexhq.com/setup_intents/si_xxxxx/cancel' => Http::response(loadFixture('setup_intent/cancelled.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->setupIntents()->cancel('si_xxxxx')->status)->toBe(SetupIntentStatus::Canceled);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/setup_intents/si_xxxxx/cancel'
        && $request->method() === 'POST');
});

it('retrieves the setup intent a client secret belongs to', function () {
    Payrex::fake();

    $intent = Payrex::setupIntents()->retrieveByClientSecret('si_xxxxx_secret_xxxxx');

    expect($intent)->toBeInstanceOf(SetupIntent::class)
        ->and($intent->id)->toBe('si_xxxxx');

    Payrex::assertSent('GET setup_intents/si_xxxxx');
});

it('refuses a client secret that does not match the setup intent it names', function () {
    Payrex::fake();

    Payrex::setupIntents()->retrieveByClientSecret('si_xxxxx_secret_guessed');
})->throws(InvalidClientSecretException::class);

it('rejects cross-resource payment intent client secrets without hitting transport', function () {
    Payrex::fake();

    expect(fn () => Payrex::setupIntents()->retrieveByClientSecret('pi_123_secret_abc'))
        ->toThrow(InvalidClientSecretException::class);

    Payrex::assertNothingSent();
});
