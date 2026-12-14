<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\InstallmentType;

final readonly class BdoInstallmentOptions extends DataObject
{
    /**
     * Create a new BDO installment options instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $installmentTypes
     * @param  list<int>  $paymentTerms
     */
    public function __construct(
        array $attributes = [],
        public array $installmentTypes = [],
        public array $paymentTerms = [],
    ) {
        $synced = array_filter([
            'installment_types' => $installmentTypes !== [] ? $installmentTypes : null,
            'payment_terms' => $paymentTerms !== [] ? $paymentTerms : null,
        ], fn (mixed $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed BDO installment options value object for sending to the PayRex API.
     *
     * @param  array<int, InstallmentType|string>  $installmentTypes
     * @param  array<int, int|string>  $paymentTerms
     */
    public static function make(
        array $installmentTypes = [],
        array $paymentTerms = [],
    ): self {
        $types = array_values(array_map(
            static fn (InstallmentType|string $type): string => $type instanceof InstallmentType ? $type->value : $type,
            $installmentTypes,
        ));

        $terms = array_values(array_map(
            static fn (int|string $term): int|string => self::toInt($term) ?? $term,
            $paymentTerms,
        ));

        return self::from(array_filter([
            'installment_types' => $types !== [] ? $types : null,
            'payment_terms' => $terms !== [] ? $terms : null,
        ], fn (mixed $value): bool => $value !== null));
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
            installmentTypes: self::castStrings($attributes, 'installment_types'),
            paymentTerms: self::castInts($attributes, 'payment_terms'),
        );
    }

    /**
     * Get the recognized installment types as enum cases.
     *
     * @return list<InstallmentType>
     */
    public function installmentTypes(): array
    {
        return self::mapEnums($this->installmentTypes, InstallmentType::class);
    }
}
