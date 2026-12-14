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
    public static function create(array $body, int $statusCode, ?string $requestId = null, ?int $retryAfter = null): self
    {
        if ($statusCode === 429) {
            return RateLimitException::fromRateLimitResponse($body, $statusCode, $requestId, $retryAfter);
        }

        $class = match ($statusCode) {
            400, 422 => InvalidRequestException::class,
            401 => AuthenticationException::class,
            404 => ResourceNotFoundException::class,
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
            ApiError::from(...),
            array_filter($rawErrors, is_array(...)),
        ));

        $detail = '';

        foreach ($errors as $error) {
            if ($error->detail !== null && trim($error->detail) !== '') {
                $detail = $error->detail;

                break;
            }
        }

        return new static( // @phpstan-ignore new.static
            message: $detail === '' ? "PayRex returned HTTP {$statusCode} without an error message." : $detail,
            errors: $errors,
            statusCode: $statusCode,
            body: $body,
            requestId: $requestId,
        );
    }

    /**
     * Get the details Laravel adds to the log entry when the exception is reported.
     *
     * The request ID is what PayRex support asks for. Each error keeps its
     * raw code, so a code this package does not know yet is still logged.
     *
     * @return array{payrex_status: int, payrex_request_id: string|null, payrex_errors: list<array{code: string|null, parameter: string|null, detail: string|null}>}
     */
    public function context(): array
    {
        return [
            'payrex_status' => $this->statusCode,
            'payrex_request_id' => $this->requestId,
            'payrex_errors' => array_map(fn (ApiError $error): array => [
                'code' => $error->rawCode(),
                'parameter' => $error->parameter,
                'detail' => $error->detail,
            ], $this->errors),
        ];
    }

    /**
     * Determine whether this error was caused by a 4xx client response.
     */
    public function isClientError(): bool
    {
        return $this->statusCode >= 400 && $this->statusCode < 500;
    }

    /**
     * Determine whether this error was caused by a 5xx PayRex server response.
     */
    public function isServerError(): bool
    {
        return $this->statusCode >= 500 && $this->statusCode < 600;
    }

    /**
     * Determine whether the failed request is transient (408 timeout, 429 rate limit, or 5xx) and safe to retry for idempotent reads.
     */
    public function isRetryable(): bool
    {
        return $this->isServerError() || in_array($this->statusCode, [408, 429], true);
    }

    /**
     * Get the first error PayRex reported.
     */
    public function firstError(): ?ApiError
    {
        return $this->errors[0] ?? null;
    }

    /**
     * Determine if PayRex reported an error with the given ErrorCode enum or raw code string.
     */
    public function hasErrorCode(ErrorCode|string $code): bool
    {
        $expected = $code instanceof ErrorCode ? $code->value : $code;

        foreach ($this->errors as $error) {
            if ($error->rawCode() === $expected) {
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
            if ($error->parameter === null || trim($error->parameter) === '') {
                continue;
            }

            $detail = $error->detail !== null && trim($error->detail) !== ''
                ? $error->detail
                : ($error->rawCode() ?? $this->getMessage());

            $messages[$error->parameter][] = $detail;
        }

        return $messages;
    }
}
