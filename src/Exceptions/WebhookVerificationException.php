<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

final class WebhookVerificationException extends PayrexException
{
    /** @internal */
    public static function missingHeader(): self
    {
        return new self('Missing Payrex-Signature header.');
    }

    /** @internal */
    public static function invalidHeader(): self
    {
        return new self('Unable to parse Payrex-Signature header.');
    }

    /** @internal */
    public static function timestampOutsideTolerance(): self
    {
        return new self('Webhook timestamp is outside the tolerance zone.');
    }

    /** @internal */
    public static function invalidSignature(): self
    {
        return new self('Webhook signature does not match the expected signature.');
    }

    /** @internal */
    public static function invalidPayload(): self
    {
        return new self('Invalid JSON payload.');
    }
}
