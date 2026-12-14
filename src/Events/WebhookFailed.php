<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PayrexObject;
use Throwable;

/**
 * Dispatched when a listener of a webhook throws, before PayRex sends the webhook again.
 *
 * Do not queue a listener of this event: an exception can hold closures in its stack trace, which cannot be serialized.
 * An exception in a queued listener does not dispatch this event. Laravel retries that listener and calls its failed() method.
 *
 * @extends PayrexEvent<PayrexObject>
 */
final class WebhookFailed extends PayrexEvent
{
    /** @param  array<array-key, mixed>  $payload */
    public function __construct(
        array $payload,
        public readonly Throwable $exception,
    ) {
        parent::__construct($payload);
    }
}
