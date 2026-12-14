<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\ApiError;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\AuthenticationException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\RateLimitException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;

it('creates a PayrexApiException from a response with errors', function () {
    $body = loadFixture('errors/validation.json');

    $exception = PayrexApiException::fromResponse($body, 400);

    expect($exception)
        ->toBeInstanceOf(PayrexApiException::class)
        ->getMessage()->toBe('Provide a value greater than or equal 2000 for amount.')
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
        ->and($exception->getMessage())->toBe('Provide a valid API key.');
});

it('creates an InvalidRequestException from a response', function () {
    $body = loadFixture('errors/validation.json');

    $exception = InvalidRequestException::fromResponse($body, 400);

    expect($exception)
        ->toBeInstanceOf(InvalidRequestException::class)
        ->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->statusCode)->toBe(400)
        ->and($exception->getMessage())->toBe('Provide a value greater than or equal 2000 for amount.');
});

it('creates a ResourceNotFoundException from a response', function () {
    $body = loadFixture('errors/resource_not_found.json');

    $exception = ResourceNotFoundException::fromResponse($body, 404);

    expect($exception)
        ->toBeInstanceOf(ResourceNotFoundException::class)
        ->toBeInstanceOf(PayrexApiException::class)
        ->and($exception->statusCode)->toBe(404)
        ->and($exception->getMessage())->toBe('Payment intent with id pi_doesnotexist does not exist. Provide a valid payment intent id.');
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
    [422, InvalidRequestException::class],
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
        ->and($exception->getPrevious())->toBe($previous);
});

it('can be retried after a timeout, a rate limit or a server error', function (int $status, bool $isRetryable) {
    expect(PayrexApiException::create([], $status)->isRetryable())->toBe($isRetryable);
})->with([
    [400, false],
    [404, false],
    [408, true],
    [422, false],
    [429, true],
    [503, true],
]);

it('skips an error without a detail or a parameter in its message and in errorsByParameter()', function () {
    $exception = PayrexApiException::create(['errors' => [
        ['code' => 'future_code', 'detail' => '   ', 'parameter' => ''],
        ['code' => 'parameter_invalid', 'detail' => 'Bad email', 'parameter' => 'email'],
    ]], 422);

    expect($exception->getMessage())->toBe('Bad email')
        ->and($exception->errorsByParameter())->toBe(['email' => ['Bad email']])
        ->and($exception->hasErrorCode('future_code'))->toBeTrue();
});

it('groups an error without a detail under its parameter by its code, or by the exception message', function () {
    $exception = PayrexApiException::create(['errors' => [
        ['code' => 'parameter_required', 'parameter' => 'amount'],
        ['parameter' => 'currency', 'detail' => ' '],
        ['code' => 'parameter_invalid', 'detail' => 'Not tied to a parameter.', 'parameter' => ''],
    ]], 400);

    expect($exception->errorsByParameter())->toBe([
        'amount' => ['parameter_required'],
        'currency' => [$exception->getMessage()],
    ]);
});

it('sorts a status code into client error, server error or neither', function (int $status, bool $clientError, bool $serverError) {
    $exception = PayrexApiException::create([], $status);

    expect($exception->isClientError())->toBe($clientError)
        ->and($exception->isServerError())->toBe($serverError);
})->with([
    [302, false, false],
    [399, false, false],
    [400, true, false],
    [499, true, false],
    [500, false, true],
    [599, false, true],
    [600, false, false],
]);

it('names the model and its key when a customer exists already or is missing', function (mixed $key, string $described) {
    $user = new UserWithPayrexCustomer;
    $user->setKeyType('string');
    $user->setIncrementing(false);
    $user->setAttribute('id', $key);

    expect(CustomerAlreadyCreatedException::forModel($user, 'cus_1')->getMessage())->toContain("UserWithPayrexCustomer [{$described}]")
        ->and(CustomerNotCreatedException::forModel($user)->getMessage())->toContain("UserWithPayrexCustomer [{$described}]");
})->with([
    'number' => [5, '5'],
    'object that converts to text' => [str('uuid-1'), 'uuid-1'],
    'none' => [null, 'null'],
]);
