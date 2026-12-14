<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Events;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use LegionHQ\LaravelPayrex\Support\Timestamp;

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
     * Determine whether a decoded webhook payload has the expected top-level object structure.
     *
     * @internal Shared by WebhookController and PayrexClient::constructEvent().
     */
    public static function isValidWebhookPayload(mixed $payload): bool
    {
        if (! is_array($payload) || $payload === [] || array_is_list($payload)) {
            return false;
        }

        $hasType = false;
        $hasData = false;

        if (array_key_exists('data', $payload)) {
            if (! is_array($payload['data']) || ($payload['data'] !== [] && array_is_list($payload['data']))) {
                return false;
            }

            $hasData = $payload['data'] !== [];
        }

        if (array_key_exists('type', $payload)) {
            if ($payload['type'] !== null && ! is_string($payload['type'])) {
                return false;
            }

            $hasType = is_string($payload['type']) && trim($payload['type']) !== '';
        }

        return $hasType || $hasData;
    }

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
     * Lifecycle events (WebhookProcessed and WebhookFailed) are emitted by the built-in
     * WebhookController and ProcessWebhook job around this call, not by dispatchWebhook()
     * itself. Call it from your own webhook controller after verifying the signature,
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
     * Get the data object class for the resource: the event class's declared resource, or for generic events the payload's resource/type.
     *
     * Concrete typed events resolve their own declared resource first so data()
     * always honors its @return TData contract even if a payload sends an unexpected
     * or missing "resource" key. Generic events (WebhookReceived, WebhookProcessed,
     * WebhookFailed, CashBalanceFundsAvailable) inspect the payload dynamically.
     *
     * @param  array<array-key, mixed>  $data
     * @return class-string<PayrexObject>
     */
    protected function dataClass(array $data): string
    {
        $declaredType = static::eventTypeOfClass();

        if ($declaredType !== null) {
            $declaredClass = PayrexObject::classFor(Str::before($declaredType->value, '.'));

            if ($declaredClass !== PayrexObject::class) {
                return $declaredClass;
            }
        }

        $class = PayrexObject::classFor($data['resource'] ?? null);

        if ($class !== PayrexObject::class) {
            return $class;
        }

        $type = $this->payload['type'] ?? null;

        if (! is_string($type)) {
            return $class;
        }

        return PayrexObject::classFor(Str::before($type, '.'));
    }

    /**
     * Get the webhook event type this event class is dispatched for, or null for generic lifecycle events.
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

        if (! is_string($id)) {
            return null;
        }

        $trimmed = trim($id);

        return $trimmed === '' ? null : $trimmed;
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
     * Determine whether a key (supporting dot notation) was present in previous_attributes.
     */
    public function hasPreviousAttribute(string $key): bool
    {
        return Arr::has($this->previousAttributes(), $key);
    }

    /**
     * Get a value from previous_attributes using dot notation, or the given default when absent.
     */
    public function previousAttribute(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->previousAttributes(), $key, $default);
    }

    /**
     * Get the time PayRex created the event, in UTC.
     */
    public function createdAt(): ?CarbonImmutable
    {
        return Timestamp::parse($this->payload['created_at'] ?? null);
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

    /**
     * Determine if the event originated from the test environment.
     */
    public function isTestMode(): bool
    {
        return ($this->payload['livemode'] ?? null) === false;
    }
}
