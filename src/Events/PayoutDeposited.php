<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\Payout;

/**
 * Dispatched when funds are successfully deposited to your bank account.
 *
 * @extends PayrexEvent<Payout>
 */
final class PayoutDeposited extends PayrexEvent {}
