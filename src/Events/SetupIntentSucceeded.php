<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\SetupIntent;

/**
 * Dispatched when a setup intent has saved a payment method.
 *
 * @extends PayrexEvent<SetupIntent>
 */
final class SetupIntentSucceeded extends PayrexEvent {}
