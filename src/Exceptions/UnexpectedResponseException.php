<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Throwable;

final class UnexpectedResponseException extends PayrexException
{
    /**
     * Create a new unexpected response exception instance.
     *
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(
        string $message,
        public readonly array $body = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * Create an exception for a successful response that does not hold the requested resource.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function forRequest(string $method, string $uri, array $body, ?Throwable $previous = null): self
    {
        return new self(
            "PayRex answered [{$method} {$uri}] successfully, but the response is not a resource: it has no \"id\".",
            $body,
            $previous,
        );
    }
}
