<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;

/**
 * Dispatched when a payment intent is authorized and ready for capture (card hold).
 *
 * @extends PayrexEvent<PaymentIntent>
 */
final class PaymentIntentAmountCapturable extends PayrexEvent {}
