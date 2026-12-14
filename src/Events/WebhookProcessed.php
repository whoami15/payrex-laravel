<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PayrexObject;

/**
 * Dispatched after all listeners for a PayRex webhook event have finished without throwing.
 *
 * @extends PayrexEvent<PayrexObject>
 */
final class WebhookProcessed extends PayrexEvent {}
