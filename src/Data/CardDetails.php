<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class CardDetails extends DataObject
{
    /**
     * Create a new card details instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $first6 = null,
        public ?string $last4 = null,
        public ?string $brand = null,
        public ?string $approvalCode = null,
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
            first6: self::castString($attributes, 'first6'),
            last4: self::castString($attributes, 'last4'),
            brand: self::castString($attributes, 'brand'),
            approvalCode: self::castString($attributes, 'approval_code'),
        );
    }
}
