<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

/**
 * Thrown when PayRex gives no response, such as after a timeout.
 *
 * PayRex may still have processed a request that creates or changes something,
 * so check it before you send the request again.
 */
final class ApiConnectionException extends PayrexException
{
    /**
     * Takes the reason as text, because the original exception holds the request, and with it the secret key.
     *
     * @internal
     */
    public static function noResponse(string $reason): self
    {
        return new self("No response from PayRex: {$reason}");
    }
}
