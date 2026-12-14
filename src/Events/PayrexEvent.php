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
use LegionHQ\LaravelPayrex\Support\Timestamp;

/**
 * @template-covariant TData of PayrexObject
 */
abstract class PayrexEvent
{
    use Dispatchable;

    /** @param  array<array-key, mixed>  $payload */
    public function __construct(
        public readonly array $payload,
    ) {}

    /**
     * Determine whether a decoded webhook body is an event of PayRex: an object with a type and data.
     *
     * @internal Shared by WebhookController and PayrexClient::constructEvent().
     *
     * @phpstan-assert-if-true array<array-key, mixed> $payload
     */
    public static function isValidWebhookPayload(mixed $payload): bool
    {
        return is_array($payload)
            && is_string($payload['type'] ?? null)
            && is_array($payload['data'] ?? null);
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
     * Dispatch WebhookReceived, then the event class for the payload's type when there is one.
     *
     * @internal Use Payrex::dispatchWebhook() in a webhook controller of your own.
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
     * Get the time PayRex created the event, in UTC.
     */
    public function createdAt(): ?CarbonImmutable
    {
        return Timestamp::parse($this->payload['created_at'] ?? null);
    }

    public function eventType(): ?WebhookEventType
    {
        $type = $this->payload['type'] ?? null;

        return is_string($type) ? WebhookEventType::tryFrom($type) : null;
    }

    public function isLiveMode(): bool
    {
        return ($this->payload['livemode'] ?? false) === true;
    }

    public function isTestMode(): bool
    {
        return ($this->payload['livemode'] ?? null) === false;
    }
}
