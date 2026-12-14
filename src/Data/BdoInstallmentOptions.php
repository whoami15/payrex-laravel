<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * @phpstan-type BdoInstallmentOptionsInput array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}
 */
final readonly class BdoInstallmentOptions extends DataObject
{
    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $installmentTypes
     * @param  list<int>  $paymentTerms
     */
    public function __construct(
        array $attributes,
        public array $installmentTypes = [],
        public array $paymentTerms = [],
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create a typed BDO installment options value object for sending to the PayRex API.
     *
     * @param  array<int, InstallmentType|string>|null  $installmentTypes
     * @param  array<int, int|string>|null  $paymentTerms
     */
    public static function make(
        ?array $installmentTypes = null,
        ?array $paymentTerms = null,
    ): self {
        return self::from(FormEncoder::normalize([
            'installment_types' => $installmentTypes,
            'payment_terms' => $paymentTerms,
        ]));
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            installmentTypes: self::castStrings($attributes, 'installment_types'),
            paymentTerms: self::castInts($attributes, 'payment_terms'),
        );
    }
}
