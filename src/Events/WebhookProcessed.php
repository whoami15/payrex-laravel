<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PayrexObject;

/**
 * Dispatched when the listeners of a webhook have finished without throwing. Queued listeners may still have to run.
 *
 * @extends PayrexEvent<PayrexObject>
 */
final class WebhookProcessed extends PayrexEvent {}
