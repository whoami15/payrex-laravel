<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PaymentSettings extends DataObject
{
    /**
     * Create a new payment settings instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes,
        public array $paymentMethods = [],
        public ?PaymentMethodOptions $paymentMethodOptions = null,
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
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            paymentMethodOptions: self::castObject($attributes, 'payment_method_options', PaymentMethodOptions::class),
        );
    }
}
