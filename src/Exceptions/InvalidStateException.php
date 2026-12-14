<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use LegionHQ\LaravelPayrex\Data\Payment;

/**
 * Thrown when a PayRex resource's current state precludes the requested operation before the write is sent.
 */
final class InvalidStateException extends PayrexException
{
    /** @param  array<array-key, mixed>  $body */
    public function __construct(
        string $message,
        public readonly array $body = [],
    ) {
        parent::__construct($message);
    }

    /** @internal */
    public static function forUnrefundablePayment(Payment $payment): self
    {
        $status = $payment->status->value ?? 'unknown';

        return new self("Payment [{$payment->id}] has nothing left to refund. Its status is \"{$status}\".", $payment->toArray());
    }
}
