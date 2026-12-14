<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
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

it('throws a PayRex exception when a successful response is not valid JSON', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_1' => Http::response('<html>Maintenance</html>', 200)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->paymentIntents()->retrieve('pi_1'))
        ->toThrow(function (UnexpectedResponseException $exception) {
            expect($exception)->toBeInstanceOf(PayrexException::class)
                ->and($exception->getMessage())->toBe('PayRex answered [GET /payment_intents/pi_1] successfully, but the response body is not valid JSON.')
                ->and($exception->body)->toBe([]);
        });
});

it('throws a PayRex exception when a successful JSON response is not a resource', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_1' => Http::response(['status' => 'ok'], 200)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->paymentIntents()->retrieve('pi_1'))
        ->toThrow(function (UnexpectedResponseException $exception) {
            expect($exception)->toBeInstanceOf(PayrexException::class)
                ->and($exception->getMessage())->toBe('PayRex answered [GET /payment_intents/pi_1] successfully, but the response is not a resource: it has no "id".')
                ->and($exception->body)->toBe(['status' => 'ok'])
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

it('throws a PayRex exception when a successful list response is not a list', function (array $body) {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response($body)]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->customers()->list())
        ->toThrow(function (UnexpectedResponseException $exception) use ($body) {
            expect($exception->getMessage())->toBe('PayRex answered [GET /customers] successfully, but the response is not a list: it has no "data" list.')
                ->and($exception->body)->toBe($body);
        });
})->with([
    'without data' => [['resource' => 'list', 'has_more' => false]],
    'with data that is not an array' => [['resource' => 'list', 'data' => 'customers']],
    'with data that is one resource' => [['resource' => 'list', 'data' => ['id' => 'cus_1', 'resource' => 'customer']]],
]);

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

it('iterates every item across pages with lazy(), requesting each page after the last ID of the page before', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::sequence()
        ->push(customerListPage(['cus_1', 'cus_2'], hasMore: true))
        ->push(customerListPage(['cus_3', 'cus_4'], hasMore: true))
        ->push(customerListPage(['cus_5'], hasMore: false)),
    ]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $customers = $client->customers()->lazy(chunkSize: 2)->all();

    expect(array_map(fn (Customer $customer) => $customer->id, $customers))->toBe([0 => 'cus_1', 1 => 'cus_2', 2 => 'cus_3', 3 => 'cus_4', 4 => 'cus_5'])
        ->and(Http::recorded()->map(fn (array $exchange) => $exchange[0]->url())->all())->toBe([
            'https://api.payrexhq.com/customers?limit=2',
            'https://api.payrexhq.com/customers?limit=2&after=cus_2',
            'https://api.payrexhq.com/customers?limit=2&after=cus_4',
        ]);
});

it('requests no page until lazy() is iterated, and no page after the item iteration stops at', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::sequence()
        ->push(customerListPage(['cus_1', 'cus_2'], hasMore: true))
        ->push(customerListPage(['cus_3', 'cus_4'], hasMore: true))
        ->push(customerListPage(['cus_5'], hasMore: false)),
    ]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $customers = $client->customers()->lazy(chunkSize: 2);

    Http::assertNothingSent();

    expect($customers->first(fn (Customer $customer) => $customer->id === 'cus_3')?->id)->toBe('cus_3');

    Http::assertSentCount(2);
});

it('throws a PayRex exception when a page says more items follow but gives no new cursor', function (array $secondPage, string $message) {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::sequence()
        ->push(customerListPage(['cus_1'], hasMore: true))
        ->push($secondPage),
    ]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->customers()->lazy(chunkSize: 1)->all())
        ->toThrow(function (UnexpectedResponseException $exception) use ($message, $secondPage) {
            expect($exception)->toBeInstanceOf(PayrexException::class)
                ->and($exception->getMessage())->toBe($message)
                ->and($exception->body)->toBe($secondPage);
        });

    Http::assertSentCount(2);
})->with([
    'the same last ID' => [customerListPage(['cus_1'], hasMore: true), 'PayRex answered [GET /customers] with "has_more": true, but with the same last ID [cus_1] again, so the next page cannot be requested.'],
    'no item' => [customerListPage([], hasMore: true), 'PayRex answered [GET /customers] with "has_more": true, but with no item with an ID, so the next page cannot be requested.'],
]);

it('refuses a lazy() chunk size below 1 before sending anything', function () {
    Http::fake();

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect(fn () => $client->customers()->lazy(chunkSize: 0))->toThrow(InvalidArgumentException::class, 'The chunk size must be at least 1; 0 given.');

    Http::assertNothingSent();
});

it('starts lazy() after the ID given in the parameter array', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(customerListPage(['cus_9'], hasMore: false))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $client->customers()->lazy(params: ['after' => 'cus_8'])->all();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customers?after=cus_8&limit=100');
});

function customerListPage(array $ids, bool $hasMore): array
{
    $customer = loadFixture('customer/list.json')['data'][0];

    return [
        'resource' => 'list',
        'has_more' => $hasMore,
        'data' => array_map(fn (string $id) => [...$customer, 'id' => $id], $ids),
    ];
}

it('reads the cursor from the query parameter that the cursorName option names, and links pages with it', function () {
    Payrex::fake(['GET customers' => ['has_more' => true]]);
    $this->app->instance('request', Request::create('/admin/customers', 'GET', [
        'cursor' => (new Cursor(['id' => 'cus_wrong']))->encode(),
        'page_cursor' => (new Cursor(['id' => 'cus_abc']))->encode(),
    ]));

    $paginator = Payrex::customers()->paginate(2, options: ['cursorName' => 'page_cursor']);

    Payrex::assertSentExactly('GET customers', ['limit' => 2, 'after' => 'cus_abc']);
    expect($paginator->nextPageUrl())->toStartWith('http://localhost/admin/customers?page_cursor=');
});

it('builds page links on the path the path option gives', function () {
    Payrex::fake(['GET customers' => ['has_more' => true]]);
    $this->app->instance('request', Request::create('/api/internal/customers'));

    $paginator = Payrex::customers()->paginate(2, options: ['path' => '/admin/customers']);

    expect($paginator->path())->toBe('/admin/customers')
        ->and($paginator->nextPageUrl())->toStartWith('/admin/customers?cursor=');
});

it('ignores a tampered or malformed pagination cursor without throwing', function (string $encodedCursor) {
    Payrex::fake();
    $this->app->instance('request', Request::create('/customers', 'GET', [
        'cursor' => $encodedCursor,
    ]));

    $paginator = Payrex::customers()->paginate(5);

    expect($paginator)->toBeInstanceOf(PayrexCursorPaginator::class);
    Payrex::assertSentExactly('GET customers', ['limit' => 5]);
})->with([
    'missing id parameter' => [base64_encode('{"_pointsToNextItems":true}')],
    'non-string id parameter' => [base64_encode('{"id":["evil"],"_pointsToNextItems":true}')],
    'empty id parameter' => [base64_encode('{"id":"","_pointsToNextItems":true}')],
]);

it('refuses a paginate() perPage below 1 before sending anything', function () {
    Payrex::fake();

    expect(fn () => Payrex::customers()->paginate(perPage: 0))
        ->toThrow(InvalidArgumentException::class, 'The per-page count must be at least 1; 0 given.');

    Payrex::assertNothingSent();
});

it('accepts an explicit Cursor or encoded cursor string in paginate() options', function () {
    Payrex::fake();

    $cursor = new Cursor(['id' => 'cus_explicit'], pointsToNextItems: true);

    Payrex::customers()->paginate(5, options: ['cursor' => $cursor]);
    Payrex::customers()->paginate(5, options: ['cursor' => $cursor->encode()]);

    Payrex::assertSentCount(2);
    Payrex::assertSentExactly('GET customers', ['limit' => 5, 'after' => 'cus_explicit']);
});

it('rejects backslashes and malformed client secrets locally without hitting the network', function (string $badSecret) {
    Payrex::fake();

    expect(fn () => Payrex::paymentIntents()->retrieveByClientSecret($badSecret))
        ->toThrow(InvalidClientSecretException::class);

    Payrex::assertNothingSent();
})->with([
    'backslash in id' => 'pi_foo\\bar_secret_abc',
    'bare prefix' => 'pi__secret_abc',
    'slash in id' => 'pi_foo/bar_secret_abc',
    'whitespace in id' => 'pi_foo bar_secret_abc',
]);

it('accepts SelfDto|string across resources, validates capture params amount, and distinguishes unrefundable payment reasons', function () {
    Payrex::fake();

    $statement = BillingStatement::from(['id' => 'bstm_self_1']);
    $session = CheckoutSession::from(['id' => 'cs_self_1']);
    $intent = PaymentIntent::from(['id' => 'pi_self_1']);
    $webhook = WebhookEndpoint::from(['id' => 'wh_self_1']);
    $customer = Customer::from(['id' => 'cus_self_1']);

    Payrex::billingStatements()->finalize($statement);
    Payrex::billingStatements()->send($statement);
    Payrex::checkoutSessions()->expire($session);
    Payrex::paymentIntents()->cancel($intent);
    Payrex::webhooks()->disable($webhook);
    Payrex::customers()->update($customer, name: 'Updated');

    Payrex::assertSent('POST billing_statements/bstm_self_1/finalize');
    Payrex::assertSent('POST billing_statements/bstm_self_1/send');
    Payrex::assertSent('POST checkout_sessions/cs_self_1/expire');
    Payrex::assertSent('POST payment_intents/pi_self_1/cancel');
    Payrex::assertSent('POST webhooks/wh_self_1/disable');
    Payrex::assertSent('PUT customers/cus_self_1', ['name' => 'Updated']);

    expect(fn () => Payrex::paymentIntents()->capture('pi_1', params: ['amount' => 0]))
        ->toThrow(InvalidArgumentException::class, 'greater than 0');

    $failedPayment = Payment::from(['id' => 'pay_failed', 'status' => 'failed', 'amount' => 5000]);
    expect(fn () => Payrex::refunds()->full($failedPayment))
        ->toThrow(InvalidStateException::class, 'payment status is "failed" and cannot be refunded.');

    $refundedPayment = Payment::from(['id' => 'pay_done', 'status' => 'paid', 'amount' => 5000, 'amount_refunded' => 5000, 'refunded' => true]);
    expect(fn () => Payrex::refunds()->full($refundedPayment))
        ->toThrow(InvalidStateException::class, 'payment has no refundable balance.');
});

it('rejects before cursor in lazy() and fixes empty-page hasMorePages, numeric ID cursor round-trip, and option whitelisting on PayrexCursorPaginator', function () {
    Payrex::fake();

    expect(fn () => Payrex::customers()->lazy(params: ['before' => 'cus_50']))
        ->toThrow(InvalidArgumentException::class, 'before');

    // Empty page must never report hasMorePages() === true
    $emptyForward = new PayrexCursorPaginator([], 10, apiHasMore: true);
    $emptyBackward = new PayrexCursorPaginator([], 10, apiHasMore: false, cursor: new Cursor(['id' => 'cus_5'], pointsToNextItems: false));
    expect($emptyForward->hasMorePages())->toBeFalse()
        ->and($emptyForward->nextCursor())->toBeNull()
        ->and($emptyBackward->hasMorePages())->toBeFalse();

    // Numeric ID item encodes string ID in cursor and round-trips through paginate()
    $numericCustomer = Customer::from(['id' => 42, 'name' => 'Numeric']);
    $page = new PayrexCursorPaginator([$numericCustomer], 1, apiHasMore: true, options: ['apiHasMore' => false, 'parameters' => ['evil']]);
    expect($page->hasMorePages())->toBeTrue()
        ->and($page->getParametersForItem($numericCustomer))->toBe(['id' => '42']);

    Payrex::customers()->paginate(1, options: ['cursor' => $page->nextCursor()]);
    Payrex::assertSentExactly('GET customers', ['limit' => 1, 'after' => '42']);
});
