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
     */
    public static function path(string $uri): void
    {
        if (trim($uri) === '' || $uri !== trim($uri) || preg_match('/[\x00-\x1F\x7F]/', $uri) === 1) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        $path = explode('?', $uri, 2)[0];

        if ($path === '' || str_contains($path, '#') || preg_match('/\s/', $path) === 1) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        if (str_contains($path, '://')) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        if (str_starts_with($path, '//') || str_contains($path, '\\')) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        if (preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $path) === 1) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        if (preg_match('#(^|/)\.\.(/|$)#', $path) === 1) {
            throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
        }

        foreach (explode('/', $path) as $segment) {
            $decodedSegment = rawurldecode($segment);

            if (
                $decodedSegment === '..'
                || str_contains($decodedSegment, '\\')
                || preg_match('/[\x00-\x1F\x7F]/', $decodedSegment) === 1
            ) {
                throw new InvalidArgumentException('PayRex request paths must be relative to the API base URL.');
            }
        }
    }
}
