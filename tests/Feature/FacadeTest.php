<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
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

it('exposes all resources via the facade', function () {
    expect(Payrex::paymentIntents())->toBeInstanceOf(PaymentIntentResource::class)
        ->and(Payrex::payments())->toBeInstanceOf(PaymentResource::class)
        ->and(Payrex::refunds())->toBeInstanceOf(RefundResource::class)
        ->and(Payrex::customers())->toBeInstanceOf(CustomerResource::class)
        ->and(Payrex::checkoutSessions())->toBeInstanceOf(CheckoutSessionResource::class)
        ->and(Payrex::webhooks())->toBeInstanceOf(WebhookResource::class)
        ->and(Payrex::billingStatements())->toBeInstanceOf(BillingStatementResource::class)
        ->and(Payrex::billingStatementLineItems())->toBeInstanceOf(BillingStatementLineItemResource::class)
        ->and(Payrex::payoutTransactions())->toBeInstanceOf(PayoutTransactionResource::class)
        ->and(Payrex::setupIntents())->toBeInstanceOf(SetupIntentResource::class)
        ->and(Payrex::customerSessions())->toBeInstanceOf(CustomerSessionResource::class);
});

it('can call resource methods through the facade', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $result = Payrex::customers()->list();

    expect($result)->toBeInstanceOf(PayrexCollection::class)
        ->and($result->data)->toHaveCount(2)
        ->and($result->data[0])->toBeInstanceOf(Customer::class);
});

it('can call resource methods through the client instance', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = app(PayrexClient::class);
    $result = $client->customers()->list();

    expect($result)->toBeInstanceOf(PayrexCollection::class)
        ->and($result->data)->toHaveCount(2)
        ->and($result->data[0])->toBeInstanceOf(Customer::class);
});

it('keeps a webhook secret out of the stack trace of a refused signature', function (Closure $secret) {
    ini_set('zend.exception_ignore_args', '0');

    expect(fn () => Payrex::constructEvent('{"id":"evt_1"}', 't=1,te=wrong,li=', $secret()))
        ->toThrow(function (WebhookVerificationException $exception) {
            expect(textInTraceArguments($exception))->toContain('{"id":"evt_1"}')
                ->not->toContain('whsk_kept_secret');
        });
})->with([
    'one secret' => [fn () => 'whsk_kept_secret'],
    'secrets during a rotation' => [fn () => ['whsk_other', 'whsk_kept_secret']],
])->after(fn () => ini_restore('zend.exception_ignore_args'));

it('keeps a tenant secret key out of the stack trace when the configuration is invalid', function () {
    ini_set('zend.exception_ignore_args', '0');
    config(['payrex.api_base_url' => 'api.payrexhq.com']);
    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();

    expect(fn () => Payrex::withSecretKey('sk_test_kept_secret'))
        ->toThrow(function (InvalidArgumentException $exception) {
            expect($exception->getMessage())->toContain('PayRex API base URL must be a full URL')
                ->and(textInTraceArguments($exception))->not->toContain('sk_test_kept_secret');
        });
})->after(fn () => ini_restore('zend.exception_ignore_args'));

it('points to Payrex::fake() when a test tries to mock the facade', function (string $method) {
    expect(fn () => Payrex::{$method}('paymentIntents'))->toThrow(
        LogicException::class,
        'The Payrex facade cannot be mocked because PayrexClient is final. Call Payrex::fake() to answer requests with sample data, then assert them with Payrex::assertSent().',
    );
})->with(['shouldReceive', 'expects', 'spy', 'partialMock']);

it('gives the public key from the config', function () {
    expect(Payrex::publicKey())->toBe('pk_test_12345');
});

it('takes a macro of the app', function () {
    PayrexClient::macro('ping', fn (): string => 'pong');

    expect(Payrex::ping())->toBe('pong');
});
