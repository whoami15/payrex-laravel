<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

final class WebhookVerificationException extends PayrexException
{
    /**
     * Create an exception for a request without a Payrex-Signature header.
     */
    public static function missingHeader(): self
    {
        return new self('Missing Payrex-Signature header.');
    }

    /**
     * Create an exception for a Payrex-Signature header that cannot be parsed.
     */
    public static function invalidHeader(): self
    {
        return new self('Unable to parse Payrex-Signature header.');
    }

    /**
     * Create an exception for a signature timestamp outside the allowed tolerance.
     */
    public static function timestampOutsideTolerance(): self
    {
        return new self('Webhook timestamp is outside the tolerance zone.');
    }

    /**
     * Create an exception for a signature that does not match the payload.
     */
    public static function invalidSignature(): self
    {
        return new self('Webhook signature does not match the expected signature.');
    }

    /**
     * Create an exception for a missing webhook secret.
     */
    public static function emptySecret(): self
    {
        return new self('Webhook secret is not configured.');
    }

    /**
     * Create an exception for a payload that is not valid JSON.
     */
    public static function invalidPayload(): self
    {
        return new self('Invalid JSON payload.');
    }
}
