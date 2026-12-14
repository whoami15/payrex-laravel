<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\ApiError;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\AuthenticationException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\RateLimitException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;

it('creates a PayrexApiException from a response with errors', function () {
    $body = loadFixture('errors/invalid_request.json');

    $exception = PayrexApiException::fromResponse($body, 400);

    expect($exception)
        ->toBeInstanceOf(PayrexApiException::class)
        ->getMessage()->toBe('The amount field is required.')
        ->and(array_map(fn (ApiError $error) => $error->toArray(), $exception->errors))->toBe($body['errors'])
        ->and($exception->statusCode)->toBe(400)
        ->and($exception->body)->toBe($body);
});

it('creates a PayrexApiException with default message when errors array is empty', function () {
    $body = ['errors' => []];

    $exception = PayrexApiException::fromResponse($body, 500);

    expect($exception->getMessage())->toBe('PayRex returned HTTP 500 without an error message.')
        ->and($exception->errors)->toBe([])
        ->and($exception->statusCode)->toBe(500);
});

it('creates a PayrexApiException with default message when errors key is missing', function () {
    $body = ['message' => 'Something went wrong'];

    $exception = PayrexApiException::fromResponse($body, 500);

    expect($exception->getMessage())->toBe('PayRex returned HTTP 500 without an error message.')
        ->and($exception->errors)->toBe([]);
});

it('creates a PayrexApiException with default message when the first error has an empty detail', function () {
    $exception = PayrexApiException::fromResponse(['errors' => [['code' => 'parameter_invalid', 'detail' => '']]], 400);

    expect($exception->getMessage())->toBe('PayRex returned HTTP 400 without an error message.')
        ->and($exception->firstError()?->detail)->toBe('');
});

it('creates an AuthenticationException from a response', function () {
    $body = loadFixture('errors/authentication.json');

    $exception = AuthenticationException::fromResponse($body, 401);

    expect($exception)
        ->toBeInstanceOf(AuthenticationException::class)
        ->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->statusCode)->toBe(401)
        ->and($exception->getMessage())->toBe('Invalid API key provided.');
});

it('creates an InvalidRequestException from a response', function () {
    $body = loadFixture('errors/invalid_request.json');

    $exception = InvalidRequestException::fromResponse($body, 400);

    expect($exception)
        ->toBeInstanceOf(InvalidRequestException::class)
        ->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->statusCode)->toBe(400)
        ->and($exception->getMessage())->toBe('The amount field is required.');
});

it('creates a ResourceNotFoundException from a response', function () {
    $body = loadFixture('errors/resource_not_found.json');

    $exception = ResourceNotFoundException::fromResponse($body, 404);

    expect($exception)
        ->toBeInstanceOf(ResourceNotFoundException::class)
        ->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->statusCode)->toBe(404)
        ->and($exception->getMessage())->toBe('The resource with ID pi_nonexistent was not found.');
});

it('WebhookVerificationException is a plain Exception, not a PayrexApiException', function () {
    $exception = new WebhookVerificationException('Invalid signature');

    expect($exception)
        ->toBeInstanceOf(Exception::class)
        ->not->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->getMessage())->toBe('Invalid signature');
});

it('WebhookVerificationException has named constructors for each error type', function () {
    expect(WebhookVerificationException::missingHeader())
        ->toBeInstanceOf(WebhookVerificationException::class)
        ->getMessage()->toBe('Missing Payrex-Signature header.');
});

it('creates the exception class that matches the status code', function (int $status, string $class) {
    expect(PayrexApiException::create(['errors' => []], $status))->toBeInstanceOf($class);
})->with([
    [400, InvalidRequestException::class],
    [401, AuthenticationException::class],
    [404, ResourceNotFoundException::class],
    [429, RateLimitException::class],
    [500, PayrexApiException::class],
    [503, PayrexApiException::class],
]);

it('exposes typed errors, the request ID and helpers', function () {
    $exception = PayrexApiException::create(loadFixture('errors/validation.json'), 400, 'req_123');

    expect($exception)->toBeInstanceOf(InvalidRequestException::class)
        ->and($exception->getMessage())->toBe('Provide a value greater than or equal 2000 for amount.')
        ->and($exception->statusCode)->toBe(400)
        ->and($exception->requestId)->toBe('req_123')
        ->and($exception->errors)->toHaveCount(2)
        ->and($exception->errors[0])->toBeInstanceOf(ApiError::class)
        ->and($exception->errors[0]['detail'])->toBe('Provide a value greater than or equal 2000 for amount.')
        ->and($exception->firstError()?->parameter)->toBe('amount')
        ->and($exception->hasErrorCode(ErrorCode::ParameterInvalid))->toBeTrue()
        ->and($exception->hasErrorCode(ErrorCode::AuthInvalid))->toBeFalse()
        ->and($exception->errorsByParameter())->toBe([
            'amount' => ['Provide a value greater than or equal 2000 for amount.'],
            'currency' => ['The currency value USD is invalid.'],
        ]);
});

it('gives Laravel the status, request ID and each error for the log entry', function () {
    $exception = PayrexApiException::create([
        'errors' => [
            ['code' => 'parameter_below_minimum', 'detail' => 'The amount must be at least 2000.', 'parameter' => 'amount'],
            ['code' => 'a_code_this_package_does_not_know', 'detail' => 'Something else.'],
        ],
    ], 400, 'req_xxxxx');

    expect($exception->context())->toBe([
        'payrex_status' => 400,
        'payrex_request_id' => 'req_xxxxx',
        'payrex_errors' => [
            ['code' => 'parameter_below_minimum', 'parameter' => 'amount', 'detail' => 'The amount must be at least 2000.'],
            ['code' => 'a_code_this_package_does_not_know', 'parameter' => null, 'detail' => 'Something else.'],
        ],
    ])
        ->and(PayrexApiException::create([], 502)->context())->toBe([
            'payrex_status' => 502,
            'payrex_request_id' => null,
            'payrex_errors' => [],
        ]);
});

it('handles a body without errors', function () {
    $exception = PayrexApiException::create([], 500);

    expect($exception->getMessage())->toBe('PayRex returned HTTP 500 without an error message.')
        ->and($exception->errors)->toBe([])
        ->and($exception->firstError())->toBeNull()
        ->and($exception->errorsByParameter())->toBe([])
        ->and($exception->requestId)->toBeNull();
});

it('treats a connection failure as a PayRex exception but not an API exception', function () {
    $exception = new ApiConnectionException('Could not connect to PayRex.');

    expect($exception)->toBeInstanceOf(PayrexException::class)
        ->and($exception)->not->toBeInstanceOf(PayrexApiException::class);
});

it('treats an unexpected response as a PayRex exception but not an API exception', function () {
    $previous = new InvalidArgumentException('A PayRex resource requires an "id" attribute.');
    $exception = UnexpectedResponseException::forRequest('POST', '/refunds', ['status' => 'ok'], $previous);

    expect($exception)->toBeInstanceOf(PayrexException::class)
        ->and($exception)->not->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->getMessage())->toBe('PayRex answered [POST /refunds] successfully, but the response is not a resource: it has no "id".')
        ->and($exception->body)->toBe(['status' => 'ok'])
        ->and($exception->getPrevious())->toBe($previous)
        ->and(UnexpectedResponseException::forRequest('POST', '/webhooks', ['secret_key' => 'whsk_leaked'])->__debugInfo()['body']['secret_key'])->toBe('[REDACTED]');
});

it('maps 422 to InvalidRequestException, treats 408/429/5xx as retryable, and supports InvalidStateException', function () {
    $e422 = PayrexApiException::create([
        'errors' => [
            ['code' => 'future_code', 'detail' => '   ', 'parameter' => ''],
            ['code' => 'parameter_invalid', 'detail' => 'Bad email', 'parameter' => 'email'],
        ],
    ], 422);

    expect($e422)->toBeInstanceOf(InvalidRequestException::class)
        ->and($e422->getMessage())->toBe('Bad email')
        ->and($e422->isClientError())->toBeTrue()
        ->and($e422->isServerError())->toBeFalse()
        ->and($e422->isRetryable())->toBeFalse()
        ->and($e422->hasErrorCode('future_code'))->toBeTrue()
        ->and($e422->hasErrorCode(ErrorCode::ParameterInvalid))->toBeTrue()
        ->and($e422->errorsByParameter())->toBe(['email' => ['Bad email']])
        ->and(PayrexApiException::create([], 408)->isRetryable())->toBeTrue()
        ->and(PayrexApiException::create([], 429)->isRetryable())->toBeTrue()
        ->and(PayrexApiException::create([], 503)->isServerError())->toBeTrue()
        ->and(PayrexApiException::create([], 503)->isRetryable())->toBeTrue()
        ->and((new ApiError([], code: ErrorCode::AuthInvalid, detail: 'Bad key'))->rawCode())->toBe('auth_invalid')
        ->and(InvalidStateException::forUncapturableIntent('pi_1'))->toBeInstanceOf(PayrexException::class);
});
