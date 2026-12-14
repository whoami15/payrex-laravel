<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use RuntimeException;

/**
 * Thrown when webhook signature verification runs without a configured webhook secret.
 *
 * It is a configuration error, not an invalid caller signature, so it is not a
 * PayrexException and is not caught by controllers catching WebhookVerificationException.
 */
final class MissingWebhookSecretException extends RuntimeException
{
    /**
     * Create an exception for webhook verification attempted without a configured secret.
     */
    public static function forVerification(): self
    {
        return new self('Webhook secret is not configured.');
    }
}
