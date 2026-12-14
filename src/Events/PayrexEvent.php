<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

/**
 * @template-covariant TData of PayrexObject
 */
abstract class PayrexEvent
{
    use Dispatchable;

    /**
     * Create a new PayRex event instance.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
    ) {}

    /**
     * @internal Use PayrexClient::constructEvent() instead.
     *
     * @param  array<array-key, mixed>  $data
     * @return self<PayrexObject>
     */
    public static function constructFrom(array $data): self
    {
        $type = $data['type'] ?? null;
        $eventClass = is_string($type) ? self::resolveEventClass($type) : null;

        if ($eventClass) {
            return new $eventClass($data);
        }

        return new WebhookReceived($data);
    }

    /**
     * Dispatch webhook events from a raw payload.
     *
     * Dispatch order:
     * 1. WebhookReceived is always dispatched first (catch-all).
     * 2. If the payload type maps to a known event class, that typed event is dispatched second.
     *
     * Both dispatches are synchronous. If any listener throws an exception, subsequent
     * dispatches are halted and the exception propagates to the caller (typically the
     * WebhookController), allowing the webhook delivery to fail and be retried by PayRex.
     *
     * Call it from your own webhook controller after verifying the signature,
     * for example with Payrex::constructEvent().
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function dispatchWebhook(array $payload): void
    {
        WebhookReceived::dispatch($payload);

        $eventType = $payload['type'] ?? null;

        if (is_string($eventType) && $eventType !== '') {
            $eventClass = self::resolveEventClass($eventType);

            if ($eventClass) {
                $eventClass::dispatch($payload);
            }
        }
    }

    /**
     * @internal
     *
     * @return class-string<PayrexEvent<PayrexObject>>|null
     */
    protected static function resolveEventClass(string $eventType): ?string
    {
        return WebhookEventType::tryFrom($eventType)?->eventClass();
    }

    /**
     * The affected resource as a typed DTO with enum casting.
     *
     * @return TData
     */
    public function data(): PayrexObject
    {
        $data = $this->payload['data'] ?? null;

        if (! is_array($data) || $data === []) {
            throw new PayrexException(
                'Webhook payload is missing the expected "data" structure.'
            );
        }

        /** @var TData $resource */
        $resource = PayrexObject::constructFrom($data);

        return $resource;
    }

    /**
     * Get the ID of the PayRex event.
     */
    public function id(): ?string
    {
        $id = $this->payload['id'] ?? null;

        return is_string($id) ? $id : null;
    }

    /**
     * Get the attributes of the resource as they were before the change that triggered the event.
     *
     * @return array<array-key, mixed>
     */
    public function previousAttributes(): array
    {
        $previousAttributes = $this->payload['previous_attributes'] ?? null;

        return is_array($previousAttributes) ? $previousAttributes : [];
    }

    /**
     * Get the time PayRex created the event, in UTC.
     */
    public function createdAt(): ?CarbonImmutable
    {
        $timestamp = $this->payload['created_at'] ?? null;

        if (! is_int($timestamp)) {
            return null;
        }

        if ($timestamp <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
    }

    /**
     * Get the webhook event type as a typed enum.
     */
    public function eventType(): ?WebhookEventType
    {
        $type = $this->payload['type'] ?? null;

        return is_string($type) ? WebhookEventType::tryFrom($type) : null;
    }

    /**
     * Determine if the event originated from the live environment.
     */
    public function isLiveMode(): bool
    {
        return ($this->payload['livemode'] ?? false) === true;
    }
}
