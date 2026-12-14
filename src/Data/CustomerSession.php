<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;

final readonly class CustomerSession extends PayrexObject
{
    /**
     * Create a new customer session instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<CustomerSessionComponent>  $components
     */
    public function __construct(
        array $attributes,
        public ?string $customerId = null,
        public ?string $clientSecret = null,
        public array $components = [],
        public ?bool $expired = null,
        public ?CarbonImmutable $expiredAt = null,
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
            customerId: self::castRelationId($attributes, 'customer'),
            clientSecret: self::castString($attributes, 'client_secret'),
            components: self::castList($attributes, 'components', CustomerSessionComponent::class),
            expired: self::castBool($attributes, 'expired'),
            expiredAt: self::castTimestamp($attributes, 'expired_at'),
        );
    }
}
