<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

final readonly class PaymentSettings extends DataObject
{
    /**
     * Create a new payment settings instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes = [],
        public array $paymentMethods = [],
        public ?PaymentMethodOptions $paymentMethodOptions = null,
    ) {
        $optionsArray = $paymentMethodOptions?->toArray();

        $synced = array_filter([
            'payment_methods' => $paymentMethods !== [] ? $paymentMethods : null,
            'payment_method_options' => $optionsArray !== null && $optionsArray !== [] ? $optionsArray : null,
        ], fn (mixed $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed payment settings value object for sending to the PayRex API.
     *
     * @param  array<int, PaymentMethodType|string>  $paymentMethods
     * @param  PaymentMethodOptions|array{card?: CardOptions|array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: BdoInstallmentOptions|array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}|null  $paymentMethodOptions
     */
    public static function make(
        array $paymentMethods = [],
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
    ): self {
        $methods = array_values(array_map(
            static fn (PaymentMethodType|string $method): string => $method instanceof PaymentMethodType ? $method->value : $method,
            $paymentMethods,
        ));

        return new self(
            paymentMethods: $methods,
            paymentMethodOptions: is_array($paymentMethodOptions)
                ? ($paymentMethodOptions !== [] ? PaymentMethodOptions::from(PaymentMethodOptions::normalizeInput($paymentMethodOptions)) : null)
                : $paymentMethodOptions,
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
