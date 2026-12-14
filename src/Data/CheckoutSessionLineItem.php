<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Support\Amount;

final readonly class CheckoutSessionLineItem extends PayrexObject
{
    /**
     * Create a new checkout session line item instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $name = null,
        public ?string $description = null,
        public ?string $image = null,
        public ?int $amount = null,
        public ?int $quantity = null,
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
            name: self::castString($attributes, 'name'),
            description: self::castString($attributes, 'description'),
            image: self::castString($attributes, 'image'),
            amount: self::castInt($attributes, 'amount'),
            quantity: self::castInt($attributes, 'quantity'),
        );
    }

    /**
     * Get the total amount in centavos for this line item (amount * quantity), or null when unset.
     */
    public function totalAmount(): ?int
    {
        if ($this->amount === null || $this->quantity === null) {
            return null;
        }

        return $this->amount * $this->quantity;
    }

    /**
     * Format the unit amount for display, or null when unset.
     */
    public function formattedAmount(string $currency = 'PHP'): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $currency);
    }

    /**
     * Format the line item total (amount * quantity) for display, or null when unset.
     */
    public function formattedTotalAmount(string $currency = 'PHP'): ?string
    {
        $total = $this->totalAmount();

        return $total === null ? null : Amount::format($total, $currency);
    }
}
