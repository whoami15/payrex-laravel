<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;

/**
 * Thrown by chargeWithPayrex() when PayRex may have charged the customer, such as after a timeout.
 *
 * Save the payment intent's ID and retrieve it before you charge the customer again.
 */
final class ChargeUnconfirmedException extends PayrexException
{
    public function __construct(
        public readonly PaymentIntent $paymentIntent,
        PayrexException $previous,
    ) {
        parent::__construct(
            "PayRex did not confirm the charge of payment intent [{$paymentIntent->id}]. Retrieve it to see whether the customer paid.",
            previous: $previous,
        );
    }
}
