<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatement;

/**
 * Dispatched when a billing statement is sent to the customer.
 *
 * @extends PayrexEvent<BillingStatement>
 */
final class BillingStatementSent extends PayrexEvent {}
