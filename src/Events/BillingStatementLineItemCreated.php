<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;

/**
 * Dispatched when a billing statement line item is created.
 *
 * @extends PayrexEvent<BillingStatementLineItem>
 */
final class BillingStatementLineItemCreated extends PayrexEvent {}
