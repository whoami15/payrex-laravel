<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\CheckoutSession;

/**
 * Dispatched when a checkout session expires.
 *
 * @extends PayrexEvent<CheckoutSession>
 */
final class CheckoutSessionExpired extends PayrexEvent {}
