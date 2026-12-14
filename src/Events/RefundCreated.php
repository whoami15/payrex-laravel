<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\Refund;

/**
 * Dispatched when a refund is initiated.
 *
 * @extends PayrexEvent<Refund>
 */
final class RefundCreated extends PayrexEvent {}
