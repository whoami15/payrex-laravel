<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;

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
     * Construct the event class for the payload's type, or WebhookReceived for a type without one.
     *
     * @internal Use PayrexClient::constructEvent() instead.
     *
     * @param  array<array-key, mixed>  $data
     * @return self<PayrexObject>
     */
    public static function constructFrom(array $data): self
    {
        $type = $data['type'] ?? null;
        $eventClass = is_string($type) ? self::resolveEventClass($type) : null;

        if ($eventClass !== null) {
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

        if (! is_string($eventType)) {
            return;
        }

        $eventClass = self::resolveEventClass($eventType);

        if ($eventClass !== null) {
            $eventClass::dispatch($payload);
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
     * Get the affected resource as a typed data object.
     *
     * @return TData
     */
    public function data(): PayrexObject
    {
        $data = $this->payload['data'] ?? null;

        if (! is_array($data) || $data === []) {
            throw UnexpectedResponseException::forWebhook($this->payload);
        }

        try {
            /** @var TData $resource */
            $resource = $this->dataClass($data)::from($data);
        } catch (InvalidArgumentException $exception) {
            throw UnexpectedResponseException::forWebhook($this->payload, $exception);
        }

        return $resource;
    }

    /**
     * Get the data object class for the resource: the one the data names, or else the one the event's type names.
     *
     * The fallback keeps data() typed for a payload without a known
     * "resource" key, such as one built by hand in a test, instead of
     * returning a plain PayrexObject where the event declares a resource.
     * The type is the one the event class is dispatched for, so a payload
     * without a "type" still hydrates the declared resource; only
     * WebhookReceived, which takes every type, reads it from the payload.
     *
     * @param  array<array-key, mixed>  $data
     * @return class-string<PayrexObject>
     */
    protected function dataClass(array $data): string
    {
        $class = PayrexObject::classFor($data['resource'] ?? null);

        if ($class !== PayrexObject::class) {
            return $class;
        }

        $type = static::eventTypeOfClass()->value ?? $this->payload['type'] ?? null;

        if (! is_string($type)) {
            return $class;
        }

        return PayrexObject::classFor(Str::before($type, '.'));
    }

    /**
     * Get the webhook event type this event class is dispatched for, or null for WebhookReceived.
     */
    protected static function eventTypeOfClass(): ?WebhookEventType
    {
        foreach (WebhookEventType::cases() as $type) {
            if ($type->eventClass() === static::class) {
                return $type;
            }
        }

        return null;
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
        $timestamp = $this->unixTimestamp($this->payload['created_at'] ?? null);

        if ($timestamp === null) {
            return null;
        }

        if ($timestamp <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
    }

    /**
     * Read a Unix timestamp the way data objects read one: an integer, a whole float or an integer string.
     *
     * A float is checked before the cast, because PHP 8.5 and later warn
     * when a cast cannot represent it.
     */
    protected function unixTimestamp(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            $integer = filter_var($value, FILTER_VALIDATE_INT);

            return $integer === false ? null : $integer;
        }

        if (! is_float($value)) {
            return null;
        }

        if ($value !== floor($value)) {
            return null;
        }

        if ($value >= (float) PHP_INT_MAX) {
            return null;
        }

        if ($value <= (float) PHP_INT_MIN) {
            return null;
        }

        return (int) $value;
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
