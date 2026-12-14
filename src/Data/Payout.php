<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PayoutStatus;

final readonly class Payout extends PayrexObject
{
    /**
     * Create a new payout instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?int $netAmount = null,
        public ?PayoutStatus $status = null,
        public ?PayoutDestination $destination = null,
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
            amount: self::castInt($attributes, 'amount'),
            netAmount: self::castInt($attributes, 'net_amount'),
            status: self::castEnum($attributes, 'status', PayoutStatus::class),
            destination: self::castObject($attributes, 'destination', PayoutDestination::class),
        );
    }
}
