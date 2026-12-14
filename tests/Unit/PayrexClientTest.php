<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Resources\BillingStatementLineItemResource;
use LegionHQ\LaravelPayrex\Resources\BillingStatementResource;
use LegionHQ\LaravelPayrex\Resources\CheckoutSessionResource;
use LegionHQ\LaravelPayrex\Resources\CustomerResource;
use LegionHQ\LaravelPayrex\Resources\CustomerSessionResource;
use LegionHQ\LaravelPayrex\Resources\PaymentIntentResource;
use LegionHQ\LaravelPayrex\Resources\PaymentResource;
use LegionHQ\LaravelPayrex\Resources\PayoutTransactionResource;
use LegionHQ\LaravelPayrex\Resources\RefundResource;
use LegionHQ\LaravelPayrex\Resources\SetupIntentResource;
use LegionHQ\LaravelPayrex\Resources\WebhookResource;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;

it('initializes all eleven resource methods', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->paymentIntents())->toBeInstanceOf(PaymentIntentResource::class)
        ->and($client->payments())->toBeInstanceOf(PaymentResource::class)
        ->and($client->refunds())->toBeInstanceOf(RefundResource::class)
        ->and($client->customers())->toBeInstanceOf(CustomerResource::class)
        ->and($client->checkoutSessions())->toBeInstanceOf(CheckoutSessionResource::class)
        ->and($client->webhooks())->toBeInstanceOf(WebhookResource::class)
        ->and($client->billingStatements())->toBeInstanceOf(BillingStatementResource::class)
        ->and($client->billingStatementLineItems())->toBeInstanceOf(BillingStatementLineItemResource::class)
        ->and($client->payoutTransactions())->toBeInstanceOf(PayoutTransactionResource::class)
        ->and($client->setupIntents())->toBeInstanceOf(SetupIntentResource::class)
        ->and($client->customerSessions())->toBeInstanceOf(CustomerSessionResource::class);
});

it('returns the configured default currency', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com', currency: 'USD');

    expect($client->defaultCurrency())->toBe('USD');
});

it('defaults currency to PHP', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->defaultCurrency())->toBe('PHP');
});

it('throws on empty secret key', function () {
    PayrexClient::make(secretKey: '');
})->throws(InvalidArgumentException::class, 'PayRex secret key cannot be empty.');

it('throws on empty base URL', function () {
    PayrexClient::make(secretKey: 'sk_test_123', baseUrl: '');
})->throws(InvalidArgumentException::class, 'PayRex API base URL cannot be empty.');

it('accepts an injected transport', function () {
    $client = new PayrexClient(new HttpTransport('sk_test_123'), 'PHP', 'whsec_x');

    expect($client->defaultCurrency())->toBe('PHP');
});

it('copies its settings onto another transport', function () {
    $client = PayrexClient::make(secretKey: 'sk_test_123', currency: 'USD');
    $copy = $client->withTransport(new PayrexFake);

    expect($copy)->not->toBe($client)
        ->and($copy->defaultCurrency())->toBe('USD')
        ->and($copy->customers()->retrieve('cus_1')->id)->toBe('cus_1');
});
