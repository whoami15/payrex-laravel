<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class BillingDetails extends DataObject
{
    /**
     * Create a new billing details instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?Address $address = null,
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
            name: self::castString($attributes, 'name'),
            email: self::castString($attributes, 'email'),
            phone: self::castString($attributes, 'phone'),
            address: self::castObject($attributes, 'address', Address::class),
        );
    }
}
