<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\PayrexClient;

it('creates a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->create(
        name: 'Juan Dela Cruz',
        email: 'juan@example.com',
        currency: 'PHP',
    );

    expect($result)->toBeInstanceOf(Customer::class)
        ->and($result->id)->toBe('cus_xxxxx')
        ->and($result->resource)->toBe('customer')
        ->and($result->name)->toBe('Juan Dela Cruz')
        ->and($result->email)->toBe('juan@example.com')
        ->and($result->currency)->toBe('PHP')
        ->and($result->billingStatementPrefix)->toBe('PKYG9MA2')
        ->and($result->nextBillingStatementSequenceNumber)->toBe('1')
        ->and($result->billing)->toBeNull()
        ->and($result->metadata)->toBe([])
        ->and($result->livemode)->toBeFalse();

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/customers'
            && $r->method() === 'POST'
            && $r['name'] === 'Juan Dela Cruz'
            && $r['email'] === 'juan@example.com'
            && $r['currency'] === 'PHP';
    });
});

it('lists customers', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->list(
        limit: 10,
    );

    expect($result)->toBeInstanceOf(PayrexCollection::class)
        ->and($result['resource'])->toBe('list')
        ->and($result['data'])->toHaveCount(2)
        ->and($result['has_more'])->toBeFalse()
        ->and($result->data)->toHaveCount(2)
        ->and($result->data[0])->toBeInstanceOf(Customer::class)
        ->and($result->data[0]->id)->toBe('cus_xxxxx')
        ->and($result->data[0]->name)->toBe('Juan Dela Cruz')
        ->and($result->data[1]->id)->toBe('cus_yyyyy')
        ->and($result->data[1]->name)->toBe('Maria Santos');

    Http::assertSent(fn ($r) => str_contains($r->url(), '/customers')
        && $r->method() === 'GET'
    );
});

it('retrieves a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->retrieve('cus_xxxxx');

    expect($result)->toBeInstanceOf(Customer::class)
        ->and($result->id)->toBe('cus_xxxxx')
        ->and($result->billingStatementPrefix)->toBe('PKYG9MA2')
        ->and($result->billing)->toBeNull();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
        && $r->method() === 'GET'
    );
});

it('updates a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/updated.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->update(
        'cus_xxxxx',
        name: 'Juan Dela Cruz Jr.',
        email: 'juan.jr@example.com',
        billingDetails: [
            'phone' => '+639181234567',
            'address' => [
                'line1' => '456 Updated St',
                'city' => 'Quezon City',
                'state' => 'NCR',
                'postal_code' => '1100',
                'country' => 'PH',
            ],
        ],
    );

    expect($result)->toBeInstanceOf(Customer::class)
        ->and($result->id)->toBe('cus_xxxxx')
        ->and($result->name)->toBe('Juan Dela Cruz Jr.')
        ->and($result->email)->toBe('juan.jr@example.com')
        ->and($result->billing)->not->toBeNull()
        ->and($result['billing']['phone'])->toBe('+639181234567')
        ->and($result['billing']['address']['city'])->toBe('Quezon City');

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
            && $r->method() === 'PUT'
            && $r['name'] === 'Juan Dela Cruz Jr.'
            && $r['email'] === 'juan.jr@example.com';
    });
});

it('deletes a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/deleted.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->delete('cus_xxxxx');

    expect($result)->toBeInstanceOf(DeletedResource::class)
        ->and($result->id)->toBe('cus_xxxxx')
        ->and($result->deleted)->toBeTrue();

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
        && $r->method() === 'DELETE'
    );
});

it('lists the saved payment methods of a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx/payment_methods*' => Http::response(loadFixture('payment_method/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $methods = $client->customers()->paymentMethods('cus_xxxxx', limit: 5);

    expect($methods)->toBeInstanceOf(PayrexCollection::class)
        ->and($methods->hasMore)->toBeFalse()
        ->and($methods->data)->toHaveCount(1)
        ->and($methods->data[0])->toBeInstanceOf(PaymentMethod::class)
        ->and($methods->data[0]->id)->toBe('pm_xxxxx')
        ->and($methods->data[0]->type)->toBe(PaymentMethodType::GCash)
        ->and($methods->data[0]->details)->toBe(['status' => 'authorized', 'phone' => null])
        ->and($methods->data[0]->billingDetails?->name)->toBe('Juan Dela Cruz')
        ->and($methods->data[0]->allowRedisplay)->toBe('unspecified');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.payrexhq.com/customers/cus_xxxxx/payment_methods')
        && $request->method() === 'GET'
        && $request['limit'] === '5');
});

it('paginates and lazily iterates the saved payment methods of a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx/payment_methods*' => Http::response(loadFixture('payment_method/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->customers()->paginatePaymentMethods('cus_xxxxx', perPage: 5);
    $lazy = $client->customers()->lazyPaymentMethods('cus_xxxxx', chunkSize: 10)->all();

    expect($paginator->items())->toHaveCount(1)
        ->and($paginator->items()[0])->toBeInstanceOf(PaymentMethod::class)
        ->and($lazy)->toHaveCount(1)
        ->and($lazy[0]->id)->toBe('pm_xxxxx');

    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.payrexhq.com/customers/cus_xxxxx/payment_methods')
        && $request->method() === 'GET'
        && $request['limit'] === '5');
});

it('deletes a saved payment method', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_xxxxx/payment_methods/pm_xxxxx' => Http::response(loadFixture('payment_method/deleted.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $deleted = $client->customers()->deletePaymentMethod('cus_xxxxx', 'pm_xxxxx');

    expect($deleted)->toBeInstanceOf(DeletedResource::class)
        ->and($deleted->id)->toBe('pm_xxxxx')
        ->and($deleted->deleted)->toBeTrue();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customers/cus_xxxxx/payment_methods/pm_xxxxx'
        && $request->method() === 'DELETE');
});
