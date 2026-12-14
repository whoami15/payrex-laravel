<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Throwable;

final class UnexpectedResponseException extends PayrexException
{
    /** @param  array<array-key, mixed>  $body */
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
     * @internal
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
     * @internal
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
     * @internal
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

    /** @internal */
    public static function forInvalidJson(string $method, string $uri): self
    {
        return new self("PayRex answered [{$method} {$uri}] successfully, but the response body is not valid JSON.");
    }

    /**
     * Create an exception for a billing statement PayRex sent, answering without it, that could not be retrieved afterwards.
     *
     * @internal
     */
    public static function forSentBillingStatement(string $id, Throwable $previous): self
    {
        return new self("PayRex sent billing statement [{$id}], but it could not be retrieved afterwards. Do not send it again.", previous: $previous);
    }

    /**
     * Create an exception for a webhook payload whose data is not a resource with an ID.
     *
     * @internal
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function forWebhook(array $payload, ?Throwable $previous = null): self
    {
        return new self('Webhook payload is missing the expected "data" structure.', $payload, $previous);
    }
}
