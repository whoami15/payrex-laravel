<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;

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
}
