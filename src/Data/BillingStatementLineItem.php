<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Support\Amount;

final readonly class BillingStatementLineItem extends PayrexObject
{
    /**
     * Create a new billing statement line item instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $description = null,
        public ?int $unitPrice = null,
        public ?int $quantity = null,
        public ?string $billingStatementId = null,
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
            description: self::castString($attributes, 'description'),
            unitPrice: self::castInt($attributes, 'unit_price'),
            quantity: self::castInt($attributes, 'quantity'),
            billingStatementId: self::castString($attributes, 'billing_statement_id'),
        );
    }

    /**
     * Get the total amount in centavos for this line item (unitPrice * quantity), or null when unset.
     */
    public function totalAmount(): ?int
    {
        if ($this->unitPrice === null || $this->quantity === null) {
            return null;
        }

        return $this->unitPrice * $this->quantity;
    }

    /**
     * Format the unit price for display, or null when unset.
     */
    public function formattedUnitPrice(string $currency = 'PHP'): ?string
    {
        return $this->unitPrice === null ? null : Amount::format($this->unitPrice, $currency);
    }

    /**
     * Format the line item total (unitPrice * quantity) for display, or null when unset.
     */
    public function formattedTotalAmount(string $currency = 'PHP'): ?string
    {
        $total = $this->totalAmount();

        return $total === null ? null : Amount::format($total, $currency);
    }
}
