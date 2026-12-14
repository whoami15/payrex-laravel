<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Illuminate\Support\Arr;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;

final readonly class WebhookEndpoint extends PayrexObject
{
    /**
     * Create a new webhook endpoint instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $events
     */
    public function __construct(
        array $attributes,
        public ?string $secretKey = null,
        public ?string $url = null,
        public array $events = [],
        public ?string $description = null,
        public ?WebhookEndpointStatus $status = null,
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create a new instance from an array of API attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            secretKey: self::castString($attributes, 'secret_key'),
            url: self::castString($attributes, 'url'),
            events: self::castStrings($attributes, 'events'),
            description: self::castString($attributes, 'description'),
            status: self::castEnum($attributes, 'status', WebhookEndpointStatus::class),
        );
    }

    /**
     * Get the object as a plain array with the signing secret redacted so it never leaks to browsers or logs.
     *
     * Read `$webhook->secretKey` or call `toArrayWithSecret()` when you explicitly need the signing secret.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return Arr::except($this->attributes, ['secret_key']);
    }

    /**
     * Get the JSON-serializable representation of the webhook endpoint with the signing secret redacted.
     *
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Get the full raw attributes including the webhook signing secret.
     *
     * @return array<array-key, mixed>
     */
    public function toArrayWithSecret(): array
    {
        return $this->attributes;
    }

    /**
     * Determine whether this webhook endpoint is enabled.
     */
    public function isEnabled(): bool
    {
        return $this->status === WebhookEndpointStatus::Enabled;
    }

    /**
     * Determine whether this webhook endpoint is disabled.
     */
    public function isDisabled(): bool
    {
        return $this->status === WebhookEndpointStatus::Disabled;
    }

    /**
     * Get the recognized subscribed webhook events as enum cases.
     *
     * @return list<WebhookEventType>
     */
    public function eventTypes(): array
    {
        return self::mapEnums($this->events, WebhookEventType::class);
    }

    /**
     * Redact the webhook signing secret from debug output such as var_dump(), dd(), and exception renderers.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'resource' => $this->resource,
            'secretKey' => $this->secretKey !== null && $this->secretKey !== '' ? '[REDACTED]' : $this->secretKey,
            'url' => $this->url,
            'events' => $this->events,
            'description' => $this->description,
            'status' => $this->status,
            'metadata' => $this->metadata,
            'livemode' => $this->livemode,
            'createdAt' => $this->createdAt,
            'updatedAt' => $this->updatedAt,
            'attributes' => $this->toArray(),
        ];
    }
}
