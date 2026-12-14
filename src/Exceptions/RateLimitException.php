<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use LegionHQ\LaravelPayrex\Data\ApiError;

final class RateLimitException extends PayrexApiException
{
    /**
     * Create a new rate limit exception instance.
     *
     * @param  list<ApiError>  $errors
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(
        string $message,
        array $errors,
        int $statusCode,
        array $body,
        ?string $requestId = null,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $errors, $statusCode, $body, $requestId);
    }

    /**
     * Create a rate limit exception from a PayRex error response body, preserving Retry-After seconds when present.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function fromRateLimitResponse(
        array $body,
        int $statusCode,
        ?string $requestId = null,
        ?int $retryAfter = null,
    ): self {
        $base = self::fromResponse($body, $statusCode, $requestId);

        return new self(
            message: $base->getMessage(),
            errors: $base->errors,
            statusCode: $base->statusCode,
            body: $base->body,
            requestId: $base->requestId,
            retryAfter: $retryAfter,
        );
    }
}
