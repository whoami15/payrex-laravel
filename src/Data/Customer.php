<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class Customer extends PayrexObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $name = null,
        public ?string $email = null,
        public ?string $currency = null,
        public ?string $billingStatementPrefix = null,
        public ?string $nextBillingStatementSequenceNumber = null,
        public ?BillingDetails $billing = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            name: self::castString($attributes, 'name'),
            email: self::castString($attributes, 'email'),
            currency: self::castString($attributes, 'currency'),
            billingStatementPrefix: self::castString($attributes, 'billing_statement_prefix'),
            nextBillingStatementSequenceNumber: self::castString($attributes, 'next_billing_statement_sequence_number'),
            billing: self::castObject($attributes, 'billing', BillingDetails::class),
        );
    }
}
