<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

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
}
