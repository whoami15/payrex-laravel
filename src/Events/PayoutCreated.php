<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\Payout;

/**
 * Dispatched when a payout is created but not yet deposited.
 *
 * @extends PayrexEvent<Payout>
 */
final class PayoutCreated extends PayrexEvent {}
