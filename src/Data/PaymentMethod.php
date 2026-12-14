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

    /**
     * Get the human-readable display label for this payment method type, or null when unknown.
     */
    public function label(): ?string
    {
        return $this->type?->label();
    }

    /**
     * Determine whether this saved payment method is a card.
     */
    public function isCard(): bool
    {
        return $this->type === PaymentMethodType::Card;
    }

    /**
     * Determine whether this saved payment method is an e-wallet (GCash, Maya, or ShopeePay).
     */
    public function isWallet(): bool
    {
        return in_array($this->type, [
            PaymentMethodType::GCash,
            PaymentMethodType::Maya,
            PaymentMethodType::ShopeePay,
        ], true);
    }

    /**
     * Get the typed card details when this saved payment method is a card.
     */
    public function card(): ?CardDetails
    {
        if ($this->type !== PaymentMethodType::Card || $this->details === []) {
            return null;
        }

        return CardDetails::from($this->details);
    }

    /**
     * Get the card's last four digits when available.
     */
    public function last4(): ?string
    {
        return self::castString($this->details, 'last4');
    }

    /**
     * Get the card brand when available.
     */
    public function brand(): ?string
    {
        return self::castString($this->details, 'brand');
    }

    /**
     * Get the wallet phone number when available (for example GCash or Maya).
     */
    public function phone(): ?string
    {
        return self::castString($this->details, 'phone');
    }
}
