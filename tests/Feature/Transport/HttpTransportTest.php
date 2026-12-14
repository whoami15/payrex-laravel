<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\AuthenticationException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\RateLimitException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;

it('sends a GET request with correct method, URL, and auth header', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_123' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents/pi_123');

    Http::assertSent(fn ($request) => $request->method() === 'GET'
        && $request->url() === 'https://api.payrexhq.com/payment_intents/pi_123'
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_123:'))
    );
});

it('sends a POST request with correct method and data', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/payment_intents', ['amount' => 10000]);

    Http::assertSent(fn ($request) => $request->method() === 'POST'
        && $request->url() === 'https://api.payrexhq.com/payment_intents'
        && $request['amount'] === 10000
    );
});

it('sends a PUT request with correct method', function () {
    Http::fake(['https://api.payrexhq.com/payments/pay_123' => Http::response(loadFixture('payment/retrieved.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('PUT', '/payments/pay_123', ['description' => 'Updated']);

    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && $request->url() === 'https://api.payrexhq.com/payments/pay_123'
    );
});

it('sends a DELETE request with correct method', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_123' => Http::response(['deleted' => true])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('DELETE', '/customers/cus_123');

    Http::assertSent(fn ($request) => $request->method() === 'DELETE'
        && $request->url() === 'https://api.payrexhq.com/customers/cus_123'
    );
});

it('returns decoded JSON array on successful response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_123' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $result = $transport->request('GET', '/payment_intents/pi_123');

    expect($result)
        ->toBeArray()
        ->and($result['id'])->toBe('pi_xxxxx')
        ->and($result['resource'])->toBe('payment_intent');
});

it('throws InvalidRequestException on 400 response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('errors/invalid_request.json'), 400)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/payment_intents', []);
})->throws(InvalidRequestException::class);

it('throws AuthenticationException on 401 response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('errors/authentication.json'), 401)]);

    $transport = new HttpTransport('sk_test_invalid', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents');
})->throws(AuthenticationException::class);

it('throws ResourceNotFoundException on 404 response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_nonexistent' => Http::response(loadFixture('errors/resource_not_found.json'), 404)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents/pi_nonexistent');
})->throws(ResourceNotFoundException::class);

it('throws RateLimitException on 429 response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(['errors' => [['detail' => 'Rate limit exceeded']]], 429)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents');
})->throws(RateLimitException::class);

it('throws PayrexApiException on 500 response', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(['errors' => [['detail' => 'Internal server error']]], 500)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents');
})->throws(PayrexApiException::class);

it('does not follow redirects', function () {
    $sentOptions = [];

    Http::fake(function ($request, array $options) use (&$sentOptions) {
        $sentOptions = $options;

        return Http::response(loadFixture('refund/created.json'));
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/refunds', ['amount' => 10000]);

    expect($sentOptions['allow_redirects'])->toBeFalse();
});

it('throws PayrexApiException on a redirect response', function () {
    Http::fake(['https://api.payrexhq.com/refunds' => Http::response('', 301, ['Location' => 'https://example.com/refunds'])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/refunds', ['amount' => 10000]);
})->throws(PayrexApiException::class, 'PayRex returned HTTP 301 without an error message.');

it('accepts custom timeout and connect timeout configuration', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_123' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 60, 10, 0, 100);

    $result = $transport->request('GET', '/payment_intents/pi_123');

    expect($result)->toBeArray()
        ->and($result['id'])->toBe('pi_xxxxx');
});

it('retries on server errors when retries configured', function () {
    $attempts = 0;

    Http::fake(function ($request) use (&$attempts) {
        $attempts++;

        if ($attempts < 3) {
            return Http::response(['errors' => [['detail' => 'Internal server error']]], 500);
        }

        return Http::response(loadFixture('payment_intent/created.json'));
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    $result = $transport->request('GET', '/payment_intents/pi_123');

    expect($result['id'])->toBe('pi_xxxxx')
        ->and($attempts)->toBe(3);
});

it('does not retry on client errors', function () {
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        return Http::response(loadFixture('errors/invalid_request.json'), 400);
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    expect(fn () => $transport->request('GET', '/payment_intents/pi_123'))
        ->toThrow(InvalidRequestException::class);

    expect($attempts)->toBe(1);
});

it('throws after all retries are exhausted', function () {
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        return Http::response(['errors' => [['detail' => 'Internal server error']]], 500);
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    expect(fn () => $transport->request('GET', '/payment_intents'))
        ->toThrow(function (PayrexApiException $e) {
            expect($e->statusCode)->toBe(500)
                ->and($e->getMessage())->toBe('Internal server error');
        });

    expect($attempts)->toBe(4);
});

it('sends a User-Agent header with the package and PHP versions with every request', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents/pi_123' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/payment_intents/pi_123');

    $packageVersion = InstalledVersions::getPrettyVersion('legionhq/laravel-payrex');

    expect($packageVersion)->toBeString();
    Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', "laravel-payrex/{$packageVersion} php/".PHP_VERSION));
});

it('throws on unsupported HTTP method', function () {
    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('PATCH', '/payment_intents/pi_123');
})->throws(InvalidArgumentException::class, 'Unsupported HTTP method: PATCH');

it('encodes top-level scalar arrays with empty bracket notation', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/payment_intents', [
        'amount' => 10000,
        'payment_methods' => ['card', 'gcash'],
    ]);

    Http::assertSent(function ($request) {
        $body = $request->body();

        return str_contains($body, 'payment_methods%5B%5D=card')
            && str_contains($body, 'payment_methods%5B%5D=gcash')
            && ! preg_match('/payment_methods%5B\d+%5D/', $body);
    });
});

it('encodes nested scalar arrays with empty bracket notation', function () {
    Http::fake(['https://api.payrexhq.com/billing_statements' => Http::response(loadFixture('billing_statement/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/billing_statements', [
        'customer_id' => 'cus_123',
        'currency' => 'PHP',
        'payment_settings' => [
            'payment_methods' => ['card', 'gcash'],
        ],
    ]);

    Http::assertSent(function ($request) {
        $body = $request->body();

        return str_contains($body, urlencode('payment_settings[payment_methods][]').'=card')
            && str_contains($body, urlencode('payment_settings[payment_methods][]').'=gcash')
            && ! preg_match('/payment_settings%5Bpayment_methods%5D%5B\d+%5D/', $body);
    });
});

it('encodes arrays of objects with empty bracket notation', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions' => Http::response(loadFixture('checkout_session/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/checkout_sessions', [
        'currency' => 'PHP',
        'line_items' => [
            ['name' => 'Item A', 'amount' => 10000, 'quantity' => 1],
            ['name' => 'Item B', 'amount' => 20000, 'quantity' => 2],
        ],
        'success_url' => 'https://example.com/success',
        'cancel_url' => 'https://example.com/cancel',
    ]);

    Http::assertSent(function ($request) {
        $body = $request->body();

        return str_contains($body, urlencode('line_items[][name]').'=Item+A')
            && str_contains($body, urlencode('line_items[][name]').'=Item+B');
    });
});

it('refuses to send a request without a secret key', function () {
    Http::fake();

    $transport = new HttpTransport('');

    expect(fn () => $transport->request('GET', '/customers'))
        ->toThrow(MissingSecretKeyException::class, 'PayRex secret key is empty. Set PAYREX_SECRET_KEY in your .env file.');

    Http::assertNothingSent();
});

it('copies itself with another secret key and keeps its settings', function () {
    Http::fake(['https://payrex.test/customers' => Http::response(loadFixture('customer/list.json'))]);

    $transport = (new HttpTransport('', 'https://payrex.test'))->withSecretKey('sk_test_tenant');
    $transport->request('GET', '/customers');

    Http::assertSent(fn ($request) => $request->url() === 'https://payrex.test/customers'
        && $request->header('Authorization') === ['Basic '.base64_encode('sk_test_tenant:')]);
});

it('refuses an empty secret key for a copy', function () {
    (new HttpTransport('sk_test_123'))->withSecretKey('');
})->throws(InvalidArgumentException::class, 'PayRex secret key cannot be empty.');

it('rejects an empty base URL', function () {
    new HttpTransport('sk_test_123', '');
})->throws(InvalidArgumentException::class, 'PayRex API base URL cannot be empty.');

it('sends a write request exactly once when the server fails', function (string $method) {
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        return Http::response(['errors' => [['code' => 'internal_system_error', 'detail' => 'Boom.']]], 500);
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    expect(fn () => $transport->request($method, '/payment_intents/pi_123', ['amount' => 10000]))
        ->toThrow(PayrexApiException::class, 'Boom.')
        ->and($attempts)->toBe(1);
})->with(['POST', 'PUT', 'DELETE']);

it('sends a write request exactly once when the connection fails', function () {
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        throw new ConnectionException('Connection refused');
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    expect(fn () => $transport->request('POST', '/payment_intents', ['amount' => 10000]))
        ->toThrow(ApiConnectionException::class)
        ->and($attempts)->toBe(1);
});

it('retries a GET request after a connection failure', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::sequence()
        ->pushFailedConnection()
        ->push(['resource' => 'list', 'has_more' => false, 'data' => []])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 3, 0);

    expect($transport->request('GET', '/customers'))->toBe(['resource' => 'list', 'has_more' => false, 'data' => []]);
});

it('wraps a connection failure and keeps the original exception', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::failedConnection()]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect(fn () => $transport->request('GET', '/customers'))
        ->toThrow(function (ApiConnectionException $exception) {
            expect($exception->getPrevious())->toBeInstanceOf(ConnectionException::class);
        });
});

it('attaches the request ID to API exceptions', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('errors/validation.json'), 400, ['X-Request-Id' => 'req_abc'])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect(fn () => $transport->request('POST', '/payment_intents', ['amount' => 5]))
        ->toThrow(function (InvalidRequestException $exception) {
            expect($exception->requestId)->toBe('req_abc');
        });
});

it('leaves the request ID empty when PayRex sends none', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('errors/validation.json'), 400)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect(fn () => $transport->request('POST', '/payment_intents', ['amount' => 5]))
        ->toThrow(function (InvalidRequestException $exception) {
            expect($exception->requestId)->toBeNull();
        });
});

it('keeps numeric metadata keys and typed values', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/payment_intents', ['amount' => 10000, 'metadata' => [123 => 'x']]);

    Http::assertSent(fn ($request) => str_contains($request->body(), 'metadata%5B123%5D=x')
        && $request['amount'] === 10000
        && $request->isForm());
});

it('sends enums as their values and dates as timestamps', function () {
    Http::fake(['https://api.payrexhq.com/checkout_sessions' => Http::response(loadFixture('checkout_session/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/checkout_sessions', [
        'submit_type' => SubmitType::Donate,
        'expires_at' => new DateTimeImmutable('@1800000000'),
    ]);

    Http::assertSent(fn ($request) => $request->body() === 'submit_type=donate&expires_at=1800000000');
});

it('refuses a URI that points at another host', function (string $uri) {
    Http::fake();

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect(fn () => $transport->request('POST', $uri, ['amount' => 1]))
        ->toThrow(InvalidArgumentException::class, 'PayRex request paths must be relative to the API base URL.');

    Http::assertNothingSent();
})->with([
    'https://evil.test/steal',
    'http://evil.test/steal',
    'ftp://evil.test/steal',
    '//evil.test/steal',
]);

it('throws a PayRex exception when an error body is not a JSON object', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_1' => Http::response('"Bad gateway"', 502)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect(fn () => $transport->request('GET', '/customers/cus_1'))
        ->toThrow(PayrexApiException::class, 'PayRex returned HTTP 502 without an error message.');
});

it('returns an empty array when a successful body is not a JSON object', function () {
    Http::fake(['https://api.payrexhq.com/things/1/ping' => Http::response('"ok"', 200)]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect($transport->request('POST', '/things/1/ping'))->toBe([]);
});

it('makes one more attempt than the number of retries', function () {
    $attempts = 0;

    Http::fake(function () use (&$attempts) {
        $attempts++;

        return Http::response(['errors' => [['code' => 'internal_system_error', 'detail' => 'Boom.']]], 500);
    });

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 1, 0);

    expect(fn () => $transport->request('GET', '/customers/cus_1'))->toThrow(PayrexApiException::class)
        ->and($attempts)->toBe(2);
});

it('sends a Content-Length that matches the encoded body', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('POST', '/payment_intents', ['amount' => 10000, 'payment_methods' => ['card', 'gcash']]);

    Http::assertSent(fn ($request) => $request->header('Content-Length') === [(string) strlen($request->body())]
        && $request->body() === 'amount=10000&payment_methods%5B%5D=card&payment_methods%5B%5D=gcash');
});

it('accepts a path whose query string holds a URL', function () {
    Http::fake(['https://api.payrexhq.com/things*' => Http::response(['id' => 'thing_1'])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);

    expect($transport->request('GET', '/things?return=https://shop.test/done'))->toBe(['id' => 'thing_1']);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/things?return=https://shop.test/done');
});

it('keeps a query string given in the path of a GET request without parameters', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/customers?limit=5');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customers?limit=5');
});

it('accepts the method in any letter case', function () {
    Http::fake(['https://api.payrexhq.com/customers/cus_1' => Http::response(loadFixture('customer/created.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('get', '/customers/cus_1');

    Http::assertSent(fn ($request) => $request->method() === 'GET');
});

it('keeps a query string given in the path when parameters are passed as well', function () {
    Http::fake(['https://api.payrexhq.com/customers*' => Http::response(loadFixture('customer/list.json'))]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/customers?limit=5', ['after' => 'cus_1']);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customers?limit=5&after=cus_1');
});

it('sends booleans in a query string as the text a form body uses', function () {
    Http::fake(['https://api.payrexhq.com/things*' => Http::response(['id' => 'thing_1'])]);

    $transport = new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100);
    $transport->request('GET', '/things', ['active' => true, 'filter' => ['archived' => false], 'limit' => 5]);

    Http::assertSent(fn ($request) => urldecode($request->url()) === 'https://api.payrexhq.com/things?active=true&filter[archived]=false&limit=5');
});
