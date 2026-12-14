<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

final readonly class PaymentMethod extends PayrexObject
{
    /**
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

    public function isCard(): bool
    {
        return $this->type === PaymentMethodType::Card;
    }

    public function card(): ?CardDetails
    {
        if ($this->type !== PaymentMethodType::Card || $this->details === []) {
            return null;
        }

        return CardDetails::from($this->details);
    }

    /**
     * Get the wallet phone number when available (for example GCash or Maya).
     */
    public function phone(): ?string
    {
        return self::castString($this->details, 'phone');
    }
}
