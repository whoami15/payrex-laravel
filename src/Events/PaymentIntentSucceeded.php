<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;

/**
 * Dispatched when a payment intent completes successfully.
 *
 * @extends PayrexEvent<PaymentIntent>
 */
final class PaymentIntentSucceeded extends PayrexEvent {}
