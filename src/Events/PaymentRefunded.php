<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\Payment;

/**
 * Dispatched when a payment is partially or fully refunded.
 *
 * @extends PayrexEvent<Payment>
 */
final class PaymentRefunded extends PayrexEvent {}
