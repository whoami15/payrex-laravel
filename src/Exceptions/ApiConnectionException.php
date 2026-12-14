<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Throwable;

final class ApiConnectionException extends PayrexException
{
    /**
     * Create an exception from a transport connection failure.
     */
    public static function fromException(Throwable $previous): self
    {
        return new self("Could not connect to PayRex: {$previous->getMessage()}", previous: $previous);
    }
}
