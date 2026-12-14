<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\BillingStatement;

/**
 * Dispatched when a billing statement is marked as uncollectible.
 *
 * @extends PayrexEvent<BillingStatement>
 */
final class BillingStatementMarkedUncollectible extends PayrexEvent {}
