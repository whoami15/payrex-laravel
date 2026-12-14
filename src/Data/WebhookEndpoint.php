<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Illuminate\Support\Arr;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use SensitiveParameter;
use SensitiveParameterValue;

final readonly class WebhookEndpoint extends PayrexObject
{
    protected SensitiveParameterValue $secretKey;

    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $events
     */
    public function __construct(
        array $attributes,
        #[SensitiveParameter]
        ?string $secretKey = null,
        public ?string $url = null,
        public array $events = [],
        public ?string $description = null,
        public ?WebhookEndpointStatus $status = null,
    ) {
        parent::__construct(Arr::except($attributes, ['secret_key']));

        $this->secretKey = new SensitiveParameterValue($secretKey);
    }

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
     * Get the secret that signs the webhooks of this endpoint, for PAYREX_WEBHOOK_SECRET.
     */
    public function secretKey(): ?string
    {
        /** @var string|null */
        return $this->secretKey->getValue();
    }

    public function isEnabled(): bool
    {
        return $this->status === WebhookEndpointStatus::Enabled;
    }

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
}
