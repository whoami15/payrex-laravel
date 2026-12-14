<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\PayrexClient;

it('creates a checkout session', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions' => Http::response(loadFixture('checkout_session/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->checkoutSessions()->create(
        currency: 'PHP',
        lineItems: [
            [
                'name' => 'Some name',
                'amount' => 10000,
                'quantity' => 5,
                'image' => 'https://some-url.com/1.jpg',
            ],
            [
                'name' => 'Some name',
                'amount' => 10000,
                'quantity' => 5,
            ],
        ],
        successUrl: 'http://some-url.com',
        cancelUrl: 'http://some-url.com',
        paymentMethods: ['card', 'gcash'],
        description: 'Some description',
        billingDetailsCollection: 'always',
        submitType: 'pay',
        paymentMethodOptions: [
            'card' => [
                'capture_type' => 'automatic',
            ],
        ],
    );

    expect($result)->toBeInstanceOf(CheckoutSession::class)
        ->and($result->id)->toBe('cs_xxxxx')
        ->and($result->resource)->toBe('checkout_session')
        ->and($result->amount)->toBe(100000)
        ->and($result->currency)->toBe('PHP')
        ->and($result->status)->toBe(CheckoutSessionStatus::Active)
        ->and($result->url)->toBe('https://checkout.payrexhq.com/c/cs_xxxxx_secret_xxxxx')
        ->and($result->clientSecret)->toBe('cs_xxxxx_secret_xxxxx')
        ->and($result->customerId)->toBeNull()
        ->and($result->customer)->toBeNull()
        ->and($result->customerReferenceId)->toBeNull()
        ->and($result->description)->toBe('Some description')
        ->and($result->successUrl)->toBe('http://some-url.com')
        ->and($result->cancelUrl)->toBe('http://some-url.com')
        ->and($result->billingDetailsCollection)->toBe(BillingDetailsCollection::Always)
        ->and($result->submitType)->toBe(SubmitType::Pay)
        ->and($result->statementDescriptor)->toBe('Override statement descriptor')
        ->and($result->expiresAt?->getTimestamp())->toBe(1721813375)
        ->and($result->paymentIntent)->not->toBeNull()
        ->and($result['payment_intent']['id'])->toBe('pi_xxxxx')
        ->and($result->paymentMethods)->toBe(['card', 'gcash'])
        ->and($result['line_items'])->toHaveCount(2)
        ->and($result['line_items'][0]['name'])->toBe('Some name')
        ->and($result['line_items'][0]['resource'])->toBe('checkout_session_line_item')
        ->and($result['line_items'][1]['image'])->toBeNull()
        ->and($result->metadata)->toBe([])
        ->and($result->livemode)->toBeFalse();

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/checkout_sessions'
            && $r->method() === 'POST'
            && $r['currency'] === 'PHP'
            && $r['success_url'] === 'http://some-url.com'
            && $r['cancel_url'] === 'http://some-url.com';
    });
});

it('retrieves a checkout session', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions/cs_xxxxx' => Http::response(loadFixture('checkout_session/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->checkoutSessions()->retrieve('cs_xxxxx');

    expect($result)->toBeInstanceOf(CheckoutSession::class)
        ->and($result->id)->toBe('cs_xxxxx')
        ->and($result->status)->toBe(CheckoutSessionStatus::Active)
        ->and($result->url)->toBe('https://checkout.payrexhq.com/c/cs_xxxxx_secret_xxxxx')
        ->and($result->paymentIntent)->not->toBeNull();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/checkout_sessions/cs_xxxxx'
        && $r->method() === 'GET'
    );
});

it('creates a checkout session with a customer', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions' => Http::response(loadFixture('checkout_session/created_with_customer.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->checkoutSessions()->create(
        lineItems: [['name' => 'Test Product', 'amount' => 10000, 'quantity' => 1]],
        paymentMethods: ['card'],
        successUrl: 'https://example.com/success',
        cancelUrl: 'https://example.com/cancel',
        customerId: 'cus_xxxxx',
    );

    expect($result)->toBeInstanceOf(CheckoutSession::class)
        ->and($result->id)->toBe('cs_xxxxx')
        ->and($result->customerId)->toBe('cus_xxxxx')
        ->and($result->customer)->toBeInstanceOf(Customer::class)
        ->and($result->customer->id)->toBe('cus_xxxxx')
        ->and($result->customer->name)->toBe('Test Customer')
        ->and($result->customer->email)->toBe('test@example.com')
        // The nested payment_intent.customer has a full expansion (with id)
        ->and($result->paymentIntent)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->paymentIntent->customer)->toBeInstanceOf(Customer::class)
        ->and($result->paymentIntent->customer->id)->toBe('cus_xxxxx')
        ->and($result->paymentIntent->customer->name)->toBe('Test Customer');

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/checkout_sessions'
            && $r->method() === 'POST'
            && $r['customer_id'] === 'cus_xxxxx';
    });
});

it('expires a checkout session', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions/cs_xxxxx/expire' => Http::response(loadFixture('checkout_session/expired.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->checkoutSessions()->expire('cs_xxxxx');

    expect($result)->toBeInstanceOf(CheckoutSession::class)
        ->and($result->id)->toBe('cs_xxxxx')
        ->and($result->status)->toBe(CheckoutSessionStatus::Expired);

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/checkout_sessions/cs_xxxxx/expire'
        && $r->method() === 'POST'
    );
});

it('lists checkout sessions', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions*' => Http::response(loadFixture('checkout_session/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $sessions = $client->checkoutSessions()->list(limit: 2);

    expect($sessions)->toBeInstanceOf(PayrexCollection::class)
        ->and($sessions->hasMore)->toBeTrue()
        ->and($sessions->data)->toHaveCount(2)
        ->and($sessions->data[0])->toBeInstanceOf(CheckoutSession::class)
        ->and($sessions->data[0]->id)->toBe('cs_xxxxx');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.payrexhq.com/checkout_sessions')
        && $request->method() === 'GET'
        && $request['limit'] === '2');
});
