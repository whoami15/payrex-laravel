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

    /**
     * Create an exception for a successful response that does not hold the requested list.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function forList(string $method, string $uri, array $body): self
    {
        return new self(
            "PayRex answered [{$method} {$uri}] successfully, but the response is not a list: it has no \"data\" list.",
            $body,
        );
    }

    /**
     * Create an exception for a list page that says more items follow but gives no new cursor to fetch them with.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function forStalledList(string $uri, ?string $cursor, array $body): self
    {
        $after = $cursor === null ? 'no item with an ID' : "the same last ID [{$cursor}] again";

        return new self(
            "PayRex answered [GET {$uri}] with \"has_more\": true, but with {$after}, so the next page cannot be requested.",
            $body,
        );
    }

    /**
     * Create an exception for a webhook payload whose data is not a resource with an ID.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function forWebhook(array $payload, ?Throwable $previous = null): self
    {
        return new self('Webhook payload is missing the expected "data" structure.', $payload, $previous);
    }
}
