<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Throwable;

/**
 * Thrown when a PayRex resource's current state precludes the requested operation before the write is sent.
 */
final class InvalidStateException extends PayrexException
{
    /**
     * Create a new invalid state exception instance.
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
     * Create an exception when capturing an intent without an explicit amount finds no capturable balance.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function forUncapturableIntent(string $id, array $body = []): self
    {
        return new self("Payment intent [{$id}] has no capturable amount.", $body);
    }

    /**
     * Create an exception when attempting a full refund on a payment that cannot be refunded.
     *
     * @param  array<array-key, mixed>  $body
     */
    public static function forUnrefundablePayment(string $id, string $reason, array $body = []): self
    {
        return new self("Payment [{$id}] cannot be refunded: {$reason}", $body);
    }
}
