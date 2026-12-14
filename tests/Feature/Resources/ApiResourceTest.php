<?php

declare(strict_types=1);

use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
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

it('exposes no idempotency key parameter on any resource method', function (string $class) {
    $parameterNames = collect((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC))
        ->flatMap(fn (ReflectionMethod $method) => array_map(
            fn (ReflectionParameter $parameter) => $parameter->getName(),
            $method->getParameters(),
        ));

    expect($parameterNames)->not->toContain('idempotencyKey');
})->with([
    PaymentIntentResource::class,
    PaymentResource::class,
    RefundResource::class,
    CustomerResource::class,
    CheckoutSessionResource::class,
    BillingStatementResource::class,
    BillingStatementLineItemResource::class,
    PayoutTransactionResource::class,
    WebhookResource::class,
    SetupIntentResource::class,
    CustomerSessionResource::class,
]);

it('never sends an Idempotency-Key header', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->paymentIntents()->create(amount: 10000, paymentMethods: ['card']);

    Http::assertSent(fn ($request) => ! $request->hasHeader('Idempotency-Key'));
});

it('encodes an ID so it cannot point the request at another endpoint', function () {
    Http::fake(['https://api.payrexhq.com/customers/*' => Http::response(loadFixture('customer/deleted.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->delete('cus_A/payment_methods/pm_B');
    $client->customers()->deletePaymentMethod('cus_A', '../pm_B?x=1');

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api.payrexhq.com/customers/cus_A%2Fpayment_methods%2Fpm_B');
    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api.payrexhq.com/customers/cus_A/payment_methods/..%2Fpm_B%3Fx%3D1');
});

it('refuses an ID that is empty or a relative path segment', function (string $id) {
    Http::fake();

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->customers()->retrieve($id))->toThrow(InvalidArgumentException::class, "[{$id}] is not a valid PayRex resource ID.")
        ->and(fn () => $client->customers()->delete($id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client->customers()->paymentMethods($id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client->customers()->deletePaymentMethod('cus_1', $id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client->payoutTransactions()->list($id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $client->billingStatements()->send($id))->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
})->with(['', '.', '..']);

it('throws a PayRex exception when a successful response is not a resource', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_1' => Http::response('<html>Maintenance</html>', 200)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->paymentIntents()->retrieve('pi_1'))
        ->toThrow(function (UnexpectedResponseException $exception) {
            expect($exception)->toBeInstanceOf(PayrexException::class)
                ->and($exception->getMessage())->toBe('PayRex answered [GET /payment_intents/pi_1] successfully, but the response is not a resource: it has no "id".')
                ->and($exception->body)->toBe([])
                ->and($exception->getPrevious())->toBeInstanceOf(InvalidArgumentException::class);
        });
});

it('keeps the body of a successful response that is not a resource', function () {
    Http::fake(['https://api.payrexhq.com/billing_statements/bstm_1/send' => Http::response(['status' => 'queued'])]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->billingStatements()->send('bstm_1'))
        ->toThrow(function (UnexpectedResponseException $exception) {
            expect($exception->body)->toBe(['status' => 'queued'])
                ->and($exception->getMessage())->toContain('[POST /billing_statements/bstm_1/send]');
        });
});

afterEach(function () {
    CursorPaginator::currentCursorResolver(fn () => null);
});

it('returns a PayrexCollection from list()', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->customers()->list();

    expect($result)->toBeInstanceOf(PayrexCollection::class)
        ->and($result->data)->toHaveCount(2)
        ->and($result->data[0])->toBeInstanceOf(Customer::class);

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/customers'
            && $r->method() === 'GET';
    });
});

it('passes params through to the API request', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->list(limit: 5, after: 'cus_test_100');

    Http::assertSent(function ($r) {
        return str_contains($r->url(), '/customers')
            && str_contains($r->url(), 'limit=5')
            && str_contains($r->url(), 'after=cus_test_100')
            && $r->method() === 'GET';
    });
});

it('returns a PayrexCursorPaginator from paginate()', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->customers()->paginate(perPage: 10);

    expect($paginator)->toBeInstanceOf(PayrexCursorPaginator::class)
        ->and($paginator->items())->toHaveCount(2)
        ->and($paginator->perPage())->toBe(10)
        ->and($paginator->items()[0])->toBeInstanceOf(Customer::class);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), '/customers')
            && str_contains($r->url(), 'limit=10')
            && $r->method() === 'GET';
    });
});

it('passes filter params through paginate()', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->paginate(perPage: 5, params: ['name' => 'Juan']);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'limit=5')
            && str_contains($r->url(), 'name=Juan')
            && $r->method() === 'GET';
    });
});

it('paginate sets limit param from perPage', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->paginate(perPage: 25);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'limit=25');
    });
});

it('paginate forwards hasMore from the API response', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response([
        'resource' => 'list',
        'has_more' => true,
        'data' => [
            ['id' => 'cus_1', 'resource' => 'customer', 'name' => 'Customer 1', 'email' => 'c1@example.com', 'currency' => 'PHP', 'livemode' => false, 'created_at' => 1700000000, 'updated_at' => 1700000000],
        ],
    ])]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->customers()->paginate(perPage: 1);

    expect($paginator->hasMorePages())->toBeTrue()
        ->and($paginator->nextCursor())->not->toBeNull()
        ->and($paginator->nextCursor()->parameter('id'))->toBe('cus_1');

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'limit=1')
            && $r->method() === 'GET';
    });
});

it('paginate returns no next cursor when API has no more pages', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->customers()->paginate(perPage: 10);

    expect($paginator->hasMorePages())->toBeFalse()
        ->and($paginator->nextCursor())->toBeNull();

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'limit=10')
            && $r->method() === 'GET';
    });
});

it('paginate sends after param when cursor points to next items', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    CursorPaginator::currentCursorResolver(fn () => new Cursor(['id' => 'cus_abc'], pointsToNextItems: true));

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->paginate(perPage: 5);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'after=cus_abc')
            && str_contains($r->url(), 'limit=5')
            && $r->method() === 'GET';
    });
});

it('paginate sends before param when cursor points to previous items', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    CursorPaginator::currentCursorResolver(fn () => new Cursor(['id' => 'cus_xyz'], pointsToNextItems: false));

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->paginate(perPage: 5);

    Http::assertSent(function ($r) {
        return str_contains($r->url(), 'before=cus_xyz')
            && str_contains($r->url(), 'limit=5')
            && $r->method() === 'GET';
    });
});

it('paginate resolves path from the current request', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->customers()->paginate(perPage: 10);

    expect($paginator->path())->toContain('http://');

    Http::assertSent(function ($r) {
        return str_contains($r->url(), '/customers')
            && $r->method() === 'GET';
    });
});
