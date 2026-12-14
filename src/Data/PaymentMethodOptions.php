<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PaymentMethodOptions extends DataObject
{
    /**
     * Create a new payment method options instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?CardOptions $card = null,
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
            card: self::castObject($attributes, 'card', CardOptions::class),
        );
    }
}
