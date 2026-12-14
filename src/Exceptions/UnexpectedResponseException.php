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
     * Create an exception for a successful response whose body is not valid JSON.
     */
    public static function forInvalidJson(string $method, string $uri): self
    {
        return new self("PayRex answered [{$method} {$uri}] successfully, but the response body is not valid JSON.");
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

    /**
     * Redact sensitive fields from the stored response body in debug output.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'message' => $this->getMessage(),
            'code' => $this->getCode(),
            'file' => $this->getFile(),
            'line' => $this->getLine(),
            'previous' => $this->getPrevious(),
            'body' => self::redactSensitiveFields($this->body),
        ];
    }

    /**
     * Recursively redact secret_key values from a raw response array before debug dumping.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    protected static function redactSensitiveFields(array $data): array
    {
        $sanitized = [];

        foreach ($data as $key => $value) {
            if ($key === 'secret_key' && is_string($value) && $value !== '') {
                $sanitized[$key] = '[REDACTED]';

                continue;
            }

            $sanitized[$key] = is_array($value) ? self::redactSensitiveFields($value) : $value;
        }

        return $sanitized;
    }
}
