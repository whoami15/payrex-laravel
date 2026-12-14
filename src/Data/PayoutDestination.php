<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PayoutDestination extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $accountName = null,
        public ?string $accountNumber = null,
        public ?string $bankName = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            accountName: self::castString($attributes, 'account_name'),
            accountNumber: self::castString($attributes, 'account_number'),
            bankName: self::castString($attributes, 'bank_name'),
        );
    }
}
