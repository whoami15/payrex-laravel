<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use LegionHQ\LaravelPayrex\Data\PayrexObject;
use Throwable;

/**
 * Dispatched when synchronous webhook handling throws or when queued ProcessWebhook permanently fails.
 *
 * Listeners for this event must be synchronous: PHP exceptions thrown inside HTTP or queue
 * pipelines capture Closure frames in their stack traces and cannot be serialized onto a queue.
 *
 * @extends PayrexEvent<PayrexObject>
 */
final class WebhookFailed extends PayrexEvent
{
    /**
     * Create a new failed webhook event instance.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(
        array $payload,
        public readonly Throwable $exception,
        public readonly int $attempt = 1,
    ) {
        parent::__construct($payload);
    }
}
