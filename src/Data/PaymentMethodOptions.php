<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * @phpstan-import-type CardOptionsInput from CardOptions
 * @phpstan-import-type BdoInstallmentOptionsInput from BdoInstallmentOptions
 *
 * @phpstan-type PaymentMethodOptionsInput array{card?: CardOptionsInput, bdo_installment?: BdoInstallmentOptionsInput}
 */
final readonly class PaymentMethodOptions extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?CardOptions $card = null,
        public ?BdoInstallmentOptions $bdoInstallment = null,
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create a typed payment method options value object for sending to the PayRex API.
     *
     * @param  CardOptions|CardOptionsInput|null  $card
     * @param  BdoInstallmentOptions|BdoInstallmentOptionsInput|null  $bdoInstallment
     */
    public static function make(
        CardOptions|array|null $card = null,
        BdoInstallmentOptions|array|null $bdoInstallment = null,
    ): self {
        return self::from(FormEncoder::normalize([
            'card' => $card,
            'bdo_installment' => $bdoInstallment,
        ]));
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            card: self::castObject($attributes, 'card', CardOptions::class),
            bdoInstallment: self::castObject($attributes, 'bdo_installment', BdoInstallmentOptions::class),
        );
    }
}
