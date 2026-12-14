<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

final class InvalidClientSecretException extends PayrexException
{
    /** @internal */
    public static function malformed(): self
    {
        return new self('The value is not a PayRex client secret.');
    }

    /** @internal */
    public static function mismatched(): self
    {
        return new self('The client secret does not match the PayRex resource it names.');
    }
}
