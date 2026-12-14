<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PayoutTransactionType;

final readonly class PayoutTransaction extends PayrexObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?int $netAmount = null,
        public ?string $transactionId = null,
        public ?PayoutTransactionType $transactionType = null,
    ) {
        parent::__construct($attributes);
    }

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

    public function isPayment(): bool
    {
        return $this->transactionType === PayoutTransactionType::Payment;
    }

    public function isRefund(): bool
    {
        return $this->transactionType === PayoutTransactionType::Refund;
    }

    public function isAdjustment(): bool
    {
        return $this->transactionType === PayoutTransactionType::Adjustment;
    }
}
