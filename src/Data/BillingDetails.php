<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * @phpstan-import-type AddressInput from Address
 *
 * @phpstan-type BillingDetailsInput array{phone?: string, address?: AddressInput}
 */
final readonly class BillingDetails extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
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
     * Create a typed billing details value object for sending to the PayRex Customers API.
     *
     * PayRex Customer `billing_details` accepts `phone` and `address` (`name` and `email`
     * are top-level customer parameters, while responses from Payment/PaymentMethod hydrate
     * all four properties via from()).
     *
     * @param  Address|AddressInput|null  $address
     */
    public static function make(
        ?string $phone = null,
        Address|array|null $address = null,
    ): self {
        return self::from(FormEncoder::normalize([
            'phone' => $phone,
            'address' => $address,
        ]));
    }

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
