<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum ErrorCode: string
{
    case AccountActivationRequired = 'account_activation_required';
    case ActionNotAllowed = 'action_not_allowed';
    case AuthInvalid = 'auth_invalid';
    case ModeMismatched = 'mode_mismatched';
    case InternalSystemError = 'internal_system_error';
    case ResourceNotFound = 'resource_not_found';
    case ResourceInvalidState = 'resource_invalid_state';
    case RouteNotFound = 'route_not_found';
    case ParameterInvalid = 'parameter_invalid';
    case ParameterTypeInvalid = 'parameter_type_invalid';
    case ParameterRequired = 'parameter_required';
    case ParameterAboveMaximum = 'parameter_above_maximum';
    case ParameterBelowMinimum = 'parameter_below_minimum';
}
