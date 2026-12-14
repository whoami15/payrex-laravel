<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\ApiError;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;

it('hydrates a PayRex error', function () {
    $error = ApiError::from(loadFixture('errors/validation.json')['errors'][0]);

    expect($error->code)->toBe(ErrorCode::ParameterBelowMinimum)
        ->and($error->detail)->toBe('Provide a value greater than or equal 2000 for amount.')
        ->and($error->parameter)->toBe('amount');
});

it('keeps an unknown code reachable through array access', function () {
    $error = ApiError::from(['code' => 'brand_new_code', 'detail' => 'Something new.']);

    expect($error->code)->toBeNull()
        ->and($error['code'])->toBe('brand_new_code')
        ->and($error->parameter)->toBeNull();
});

it('maps the route_not_found code', function () {
    expect(ApiError::from(loadFixture('errors/route_not_found.json')['errors'][0])->code)->toBe(ErrorCode::RouteNotFound);
});

it('maps the resource_invalid_state code', function () {
    $error = ApiError::from(loadFixture('errors/resource_invalid_state.json')['errors'][0]);

    expect($error->code)->toBe(ErrorCode::ResourceInvalidState)
        ->and($error->parameter)->toBeNull();
});

it('maps the action_not_allowed code', function () {
    expect(ApiError::from(['code' => 'action_not_allowed', 'detail' => 'Action not allowed'])->code)->toBe(ErrorCode::ActionNotAllowed);
});

it('has no code when PayRex sends an empty one', function () {
    expect(ApiError::from(['code' => ''])->rawCode())->toBeNull();
});
