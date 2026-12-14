<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

final readonly class PaymentMethodDetails extends DataObject
{
    /**
     * Create a new payment method details instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?PaymentMethodType $type = null,
        public ?CardDetails $card = null,
        public ?QrPhDetails $qrph = null,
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
            type: self::castEnum($attributes, 'type', PaymentMethodType::class)
                ?? self::castEnum($attributes, 'payment_method_type', PaymentMethodType::class),
            card: self::castObject($attributes, 'card', CardDetails::class),
            qrph: self::castObject($attributes, 'qrph', QrPhDetails::class),
        );
    }
}
