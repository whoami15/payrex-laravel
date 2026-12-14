<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use RuntimeException;

/**
 * Thrown when a request is sent without a PayRex secret key configured.
 *
 * It is a configuration error, not a failed request, so it is not a
 * PayrexException and is not caught by code that handles PayRex failures.
 */
final class MissingSecretKeyException extends RuntimeException
{
    /**
     * Create an exception for a request sent without a secret key.
     */
    public static function forRequest(): self
    {
        return new self('PayRex secret key is empty. Set PAYREX_SECRET_KEY in your .env file.');
    }
}
