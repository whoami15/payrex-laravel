<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class Address extends DataObject
{
    /**
     * Create a new address instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes = [],
        public ?string $line1 = null,
        public ?string $line2 = null,
        public ?string $city = null,
        public ?string $state = null,
        public ?string $postalCode = null,
        public ?string $country = null,
    ) {
        $synced = array_filter([
            'line1' => $line1,
            'line2' => $line2,
            'city' => $city,
            'state' => $state,
            'postal_code' => $postalCode,
            'country' => $country,
        ], fn (?string $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed address value object for sending to the PayRex API.
     */
    public static function make(
        ?string $line1 = null,
        ?string $line2 = null,
        ?string $city = null,
        ?string $state = null,
        ?string $postalCode = null,
        ?string $country = null,
    ): self {
        return new self(
            line1: $line1,
            line2: $line2,
            city: $city,
            state: $state,
            postalCode: $postalCode,
            country: $country,
        );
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
            line1: self::castString($attributes, 'line1'),
            line2: self::castString($attributes, 'line2'),
            city: self::castString($attributes, 'city'),
            state: self::castString($attributes, 'state'),
            postalCode: self::castString($attributes, 'postal_code'),
            country: self::castString($attributes, 'country'),
        );
    }
}
