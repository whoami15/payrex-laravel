<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatement;

/**
 * Dispatched 5 days before a billing statement's due date.
 *
 * @extends PayrexEvent<BillingStatement>
 */
final class BillingStatementWillBeDue extends PayrexEvent {}
