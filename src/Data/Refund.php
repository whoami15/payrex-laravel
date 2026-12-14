<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Enums\RefundStatus;
use LegionHQ\LaravelPayrex\Support\Amount;

final readonly class Refund extends PayrexObject
{
    /**
     * Create a new refund instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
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
            currency: self::castString($attributes, 'currency'),
            status: self::castEnum($attributes, 'status', RefundStatus::class),
            description: self::castString($attributes, 'description'),
            reason: self::castEnum($attributes, 'reason', RefundReason::class),
            remarks: self::castString($attributes, 'remarks'),
            paymentId: self::castString($attributes, 'payment_id'),
        );
    }

    /**
     * Determine whether this refund has succeeded.
     */
    public function isSucceeded(): bool
    {
        return $this->status === RefundStatus::Succeeded;
    }

    /**
     * Determine whether this refund is still pending.
     */
    public function isPending(): bool
    {
        return $this->status === RefundStatus::Pending;
    }

    /**
     * Determine whether this refund failed.
     */
    public function isFailed(): bool
    {
        return $this->status === RefundStatus::Failed;
    }

    /**
     * Format the refund amount for display, or null when unset.
     */
    public function formattedAmount(): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $this->currency ?? 'PHP');
    }
}
