<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use InvalidArgumentException;

/**
 * The request rules every transport enforces, so the fake refuses what the HTTP transport refuses.
 *
 * @internal
 */
final class RequestGuard
{
    /**
     * Normalize the HTTP method and ensure it is one the PayRex API uses.
     *
     * @return 'DELETE'|'GET'|'POST'|'PUT'
     */
    public static function method(string $method): string
    {
        $method = strtoupper($method);

        return match ($method) {
            'GET', 'POST', 'PUT', 'DELETE' => $method,
            default => throw new InvalidArgumentException("Unsupported HTTP method: {$method}"),
        };
    }

    /**
     * Ensure the URI is a path on the API base URL, so the secret key never reaches another host.
     */
    public static function path(string $uri): void
    {
        $path = explode('?', $uri, 2)[0];

        if (str_contains($path, '://')) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        if (str_starts_with($path, '//')) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }
    }
}
