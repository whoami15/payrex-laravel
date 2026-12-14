<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;

/**
 * Dispatched when a billing statement line item is modified.
 *
 * @extends PayrexEvent<BillingStatementLineItem>
 */
final class BillingStatementLineItemUpdated extends PayrexEvent {}
