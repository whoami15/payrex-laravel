<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class BillingStatementLineItem extends PayrexObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $description = null,
        public ?int $unitPrice = null,
        public ?int $quantity = null,
        public ?string $billingStatementId = null,
    ) {
        parent::__construct($attributes);
    }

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
}
