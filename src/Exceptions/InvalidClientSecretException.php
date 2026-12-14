<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

final class InvalidClientSecretException extends PayrexException
{
    /**
     * Create an exception for a value that is not a PayRex client secret.
     */
    public static function malformed(): self
    {
        return new self('The value is not a PayRex client secret.');
    }

    /**
     * Create an exception for a client secret that does not belong to the resource its ID names.
     */
    public static function mismatched(): self
    {
        return new self('The client secret does not match the PayRex resource it names.');
    }
}
