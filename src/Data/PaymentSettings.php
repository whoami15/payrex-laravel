<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * @phpstan-import-type CardOptionsInput from CardOptions
 * @phpstan-import-type BdoInstallmentOptionsInput from BdoInstallmentOptions
 *
 * @phpstan-type PaymentSettingsInput array{payment_methods?: array<int, PaymentMethodType|string>, payment_method_options?: array{card?: array{allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}}}
 */
final readonly class PaymentSettings extends DataObject
{
    /**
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
     * Create a typed payment settings value object for sending to the PayRex API.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  PaymentMethodOptions|array{card?: CardOptions|CardOptionsInput, bdo_installment?: BdoInstallmentOptions|BdoInstallmentOptionsInput}|null  $paymentMethodOptions
     */
    public static function make(
        ?array $paymentMethods = null,
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
    ): self {
        return self::from(FormEncoder::normalize([
            'payment_methods' => $paymentMethods,
            'payment_method_options' => $paymentMethodOptions,
        ]));
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            paymentMethodOptions: self::castObject($attributes, 'payment_method_options', PaymentMethodOptions::class),
        );
    }

    /**
     * Get the recognized payment method types as enum cases.
     *
     * @return list<PaymentMethodType>
     */
    public function paymentMethodTypes(): array
    {
        return self::mapEnums($this->paymentMethods, PaymentMethodType::class);
    }
}
