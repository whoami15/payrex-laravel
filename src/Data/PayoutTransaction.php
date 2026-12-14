<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PayoutTransactionType;
use LegionHQ\LaravelPayrex\Support\Amount;

final readonly class PayoutTransaction extends PayrexObject
{
    /**
     * Create a new payout transaction instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?int $netAmount = null,
        public ?string $transactionId = null,
        public ?PayoutTransactionType $transactionType = null,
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
            transactionId: self::castString($attributes, 'transaction_id'),
            transactionType: self::castEnum($attributes, 'transaction_type', PayoutTransactionType::class),
        );
    }

    /**
     * Determine whether this payout transaction is a customer payment.
     */
    public function isPayment(): bool
    {
        return $this->transactionType === PayoutTransactionType::Payment;
    }

    /**
     * Determine whether this payout transaction is a refund deduction.
     */
    public function isRefund(): bool
    {
        return $this->transactionType === PayoutTransactionType::Refund;
    }

    /**
     * Determine whether this payout transaction is an account adjustment.
     */
    public function isAdjustment(): bool
    {
        return $this->transactionType === PayoutTransactionType::Adjustment;
    }

    /**
     * Format the transaction amount for display, or null when unset.
     */
    public function formattedAmount(string $currency = 'PHP'): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $currency);
    }

    /**
     * Format the net transaction amount for display, or null when unset.
     */
    public function formattedNetAmount(string $currency = 'PHP'): ?string
    {
        return $this->netAmount === null ? null : Amount::format($this->netAmount, $currency);
    }
}
