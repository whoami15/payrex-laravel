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
     * Ensure the URI is a safe relative path on the API base URL, so the secret key never reaches another host.
     *
     * A "#" is refused in the query string too, because everything after it would not be sent.
     */
    public static function path(string $uri): void
    {
        if (preg_match('~\A/?[A-Za-z0-9_-]+(/[A-Za-z0-9_-]+)*/?(\?[^\x00-\x20\x7F#]*)?\z~', $uri) !== 1) {
            throw new InvalidArgumentException("PayRex request paths must be relative to the API base URL; [{$uri}] given. Pass query parameters through \$params, which encodes them.");
        }
    }
}
