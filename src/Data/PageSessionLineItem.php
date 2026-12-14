<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PageSessionLineItem extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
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
}
