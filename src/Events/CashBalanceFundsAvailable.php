<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PayrexObject;

/**
 * Dispatched when funds are available in a cash balance.
 *
 * @extends PayrexEvent<PayrexObject>
 */
final class CashBalanceFundsAvailable extends PayrexEvent {}
