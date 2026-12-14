<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class CheckoutSessionLineItem extends PayrexObject
{
    /**
     * Create a new checkout session line item instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $name = null,
        public ?string $description = null,
        public ?string $image = null,
        public ?int $amount = null,
        public ?int $quantity = null,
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
            description: self::castString($attributes, 'description'),
            image: self::castString($attributes, 'image'),
            amount: self::castInt($attributes, 'amount'),
            quantity: self::castInt($attributes, 'quantity'),
        );
    }
}
