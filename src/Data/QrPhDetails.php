<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class QrPhDetails extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $accountName = null,
        public ?string $last4AccountNumber = null,
        public ?string $accountInstitution = null,
        public ?string $accountInstitutionName = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            accountName: self::castString($attributes, 'account_name'),
            last4AccountNumber: self::castString($attributes, 'last4_account_number'),
            accountInstitution: self::castString($attributes, 'account_institution'),
            accountInstitutionName: self::castString($attributes, 'account_institution_name'),
        );
    }
}
