<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PayoutStatus;
use LegionHQ\LaravelPayrex\Support\Amount;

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

    /**
     * Determine whether this payout is pending.
     */
    public function isPending(): bool
    {
        return $this->status === PayoutStatus::Pending;
    }

    /**
     * Determine whether this payout is currently in transit to the bank account.
     */
    public function isInTransit(): bool
    {
        return $this->status === PayoutStatus::InTransit;
    }

    /**
     * Determine whether this payout has been deposited successfully.
     */
    public function isSuccessful(): bool
    {
        return $this->status === PayoutStatus::Successful;
    }

    /**
     * Determine whether this payout failed.
     */
    public function isFailed(): bool
    {
        return $this->status === PayoutStatus::Failed;
    }

    /**
     * Format the gross payout amount for display, or null when unset.
     */
    public function formattedAmount(string $currency = 'PHP'): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $currency);
    }

    /**
     * Format the net payout amount for display, or null when unset.
     */
    public function formattedNetAmount(string $currency = 'PHP'): ?string
    {
        return $this->netAmount === null ? null : Amount::format($this->netAmount, $currency);
    }
}
