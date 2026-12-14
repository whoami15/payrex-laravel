<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\Refund;

/**
 * Dispatched when a refund status changes.
 *
 * @extends PayrexEvent<Refund>
 */
final class RefundUpdated extends PayrexEvent {}
