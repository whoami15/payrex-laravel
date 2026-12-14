<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

final readonly class PaymentMethod extends PayrexObject
{
    /**
     * Create a new payment method instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>  $details
     */
    public function __construct(
        array $attributes,
        public ?PaymentMethodType $type = null,
        public array $details = [],
        public ?BillingDetails $billingDetails = null,
        public ?string $allowRedisplay = null,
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
            type: self::castEnum($attributes, 'type', PaymentMethodType::class),
            details: self::castArray($attributes, 'details'),
            billingDetails: self::castObject($attributes, 'billing_details', BillingDetails::class),
            allowRedisplay: self::castString($attributes, 'allow_redisplay'),
        );
    }
}
