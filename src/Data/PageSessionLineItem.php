<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Support\Amount;

final readonly class PageSessionLineItem extends DataObject
{
    /**
     * Create a new PayRex Page storefront line item instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $id = null,
        public ?string $priceId = null,
        public ?int $priceAmount = null,
        public ?string $priceDescription = null,
        public ?string $productId = null,
        public ?string $productName = null,
        public ?string $productDescription = null,
        public ?int $quantity = null,
        public ?int $totalAmount = null,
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
            id: self::castString($attributes, 'id'),
            priceId: self::castString($attributes, 'price_id'),
            priceAmount: self::castInt($attributes, 'price_amount'),
            priceDescription: self::castString($attributes, 'price_description'),
            productId: self::castString($attributes, 'product_id'),
            productName: self::castString($attributes, 'product_name'),
            productDescription: self::castString($attributes, 'product_description'),
            quantity: self::castInt($attributes, 'quantity'),
            totalAmount: self::castInt($attributes, 'total_amount'),
        );
    }

    /**
     * Format the unit price amount for display, or null when unset.
     */
    public function formattedPriceAmount(string $currency = 'PHP'): ?string
    {
        return $this->priceAmount === null ? null : Amount::format($this->priceAmount, $currency);
    }

    /**
     * Format the line item total amount for display, or null when unset.
     */
    public function formattedTotalAmount(string $currency = 'PHP'): ?string
    {
        return $this->totalAmount === null ? null : Amount::format($this->totalAmount, $currency);
    }
}
