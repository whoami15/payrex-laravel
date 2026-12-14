<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use LegionHQ\LaravelPayrex\Data\ApiError;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;

class PayrexApiException extends PayrexException
{
    /**
     * Create a new PayRex API exception instance.
     *
     * @param  list<ApiError>  $errors
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(
        string $message,
        public readonly array $errors,
        public readonly int $statusCode,
        public readonly array $body,
        public readonly ?string $requestId = null,
    ) {
        parent::__construct($message, $statusCode);
    }

    /**
     * Create the exception class that matches the response status code.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function create(array $body, int $statusCode, ?string $requestId = null): self
    {
        $class = match ($statusCode) {
            400 => InvalidRequestException::class,
            401 => AuthenticationException::class,
            404 => ResourceNotFoundException::class,
            429 => RateLimitException::class,
            default => self::class,
        };

        return $class::fromResponse($body, $statusCode, $requestId);
    }

    /**
     * Create an exception from a PayRex error response body.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function fromResponse(array $body, int $statusCode, ?string $requestId = null): static
    {
        $rawErrors = is_array($body['errors'] ?? null) ? $body['errors'] : [];

        $errors = array_values(array_map(
            fn (array $error): ApiError => ApiError::from($error),
            array_filter($rawErrors, is_array(...)),
        ));

        $firstError = $errors[0] ?? null;

        return new static( // @phpstan-ignore new.static
            message: $firstError->detail ?? "PayRex returned HTTP {$statusCode} without an error message.",
            errors: $errors,
            statusCode: $statusCode,
            body: $body,
            requestId: $requestId,
        );
    }

    /**
     * Get the first error PayRex reported.
     */
    public function firstError(): ?ApiError
    {
        return $this->errors[0] ?? null;
    }

    /**
     * Determine if PayRex reported an error with the given code.
     */
    public function hasErrorCode(ErrorCode $code): bool
    {
        foreach ($this->errors as $error) {
            if ($error->code === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the error details grouped by the parameter they refer to.
     *
     * @return array<string, list<string>>
     */
    public function errorsByParameter(): array
    {
        $messages = [];

        foreach ($this->errors as $error) {
            if ($error->parameter === null) {
                continue;
            }

            $messages[$error->parameter][] = (string) $error->detail;
        }

        return $messages;
    }
}
