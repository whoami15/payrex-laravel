<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatement;

/**
 * Dispatched 5 days after a billing statement becomes past due.
 *
 * @extends PayrexEvent<BillingStatement>
 */
final class BillingStatementOverdue extends PayrexEvent {}
