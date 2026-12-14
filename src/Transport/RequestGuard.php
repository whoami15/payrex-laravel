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
        $path = explode('?', $uri, 2)[0];

        $isRelativePath = $path !== ''
            && $uri === trim($uri)
            && preg_match('/[\x00-\x1F\x7F#]/', $uri) !== 1
            && preg_match('/\s/', $path) !== 1
            && preg_match('#^//|://|^[a-z][a-z0-9+.-]*:#i', $path) !== 1
            && preg_match('/[\x00-\x1F\x7F\\\\]/', rawurldecode($path)) !== 1
            && ! in_array('..', array_map(rawurldecode(...), explode('/', $path)), true);

        if (! $isRelativePath) {
            throw new InvalidArgumentException("PayRex request paths must be relative to the API base URL; [{$uri}] given. Pass query parameters through \$params, which encodes them.");
        }
    }
}
