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
        array $attributes = [],
        public ?string $name = null,
        public ?string $email = null,
        public ?string $phone = null,
        public ?Address $address = null,
    ) {
        $addressArray = $address?->toArray();

        $synced = array_filter([
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'address' => $addressArray !== null && $addressArray !== [] ? $addressArray : null,
        ], fn (mixed $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed billing details value object for sending to the PayRex Customers API.
     *
     * PayRex Customer `billing_details` accepts `phone` and `address` (`name` and `email`
     * are top-level customer parameters, while responses from Payment/PaymentMethod hydrate
     * all four properties via from()).
     *
     * @param  Address|array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}|null  $address
     */
    public static function make(
        ?string $phone = null,
        Address|array|null $address = null,
    ): self {
        return new self(
            phone: $phone,
            address: is_array($address) ? ($address !== [] ? Address::from($address) : null) : $address,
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
            name: self::castString($attributes, 'name'),
            email: self::castString($attributes, 'email'),
            phone: self::castString($attributes, 'phone'),
            address: self::castObject($attributes, 'address', Address::class),
        );
    }
}
