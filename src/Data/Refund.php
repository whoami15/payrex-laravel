<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Enums\RefundStatus;

final readonly class Refund extends PayrexObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?RefundStatus $status = null,
        public ?string $description = null,
        public ?RefundReason $reason = null,
        public ?string $remarks = null,
        public ?string $paymentId = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            amount: self::castInt($attributes, 'amount'),
            currency: self::castString($attributes, 'currency'),
            status: self::castEnum($attributes, 'status', RefundStatus::class),
            description: self::castString($attributes, 'description'),
            reason: self::castEnum($attributes, 'reason', RefundReason::class),
            remarks: self::castString($attributes, 'remarks'),
            paymentId: self::castString($attributes, 'payment_id'),
        );
    }

    public function isSucceeded(): bool
    {
        return $this->status === RefundStatus::Succeeded;
    }

    public function isPending(): bool
    {
        return $this->status === RefundStatus::Pending;
    }

    public function isFailed(): bool
    {
        return $this->status === RefundStatus::Failed;
    }
}
