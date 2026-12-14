<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\PaymentOrigin;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;

final readonly class Payment extends PayrexObject
{
    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  array<array-key, mixed>  $pageSession
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?int $amountRefunded = null,
        public ?BillingDetails $billing = null,
        public ?string $currency = null,
        public ?string $description = null,
        public ?int $fee = null,
        public ?int $netAmount = null,
        public ?string $paymentIntentId = null,
        public ?PaymentMethodDetails $paymentMethod = null,
        public ?PaymentStatus $status = null,
        public ?Customer $customer = null,
        public ?string $customerId = null,
        public array $pageSession = [],
        public ?bool $refunded = null,
        public ?PaymentOrigin $origin = null,
        public ?int $consolidatedNetAmount = null,
        public ?string $consolidatedStatus = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            amount: self::castInt($attributes, 'amount'),
            amountRefunded: self::castInt($attributes, 'amount_refunded'),
            billing: self::castObject($attributes, 'billing', BillingDetails::class),
            currency: self::castString($attributes, 'currency'),
            description: self::castString($attributes, 'description'),
            fee: self::castInt($attributes, 'fee'),
            netAmount: self::castInt($attributes, 'net_amount'),
            paymentIntentId: self::castString($attributes, 'payment_intent_id'),
            paymentMethod: self::castObject($attributes, 'payment_method', PaymentMethodDetails::class),
            status: self::castEnum($attributes, 'status', PaymentStatus::class),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
            pageSession: self::castArray($attributes, 'page_session'),
            refunded: self::castBool($attributes, 'refunded'),
            origin: self::castEnum($attributes, 'origin', PaymentOrigin::class),
            consolidatedNetAmount: self::castInt($attributes, 'consolidated_net_amount'),
            consolidatedStatus: self::castString($attributes, 'consolidated_status'),
        );
    }

    public function isPaid(): bool
    {
        return $this->status === PaymentStatus::Paid;
    }

    public function isFailed(): bool
    {
        return $this->status === PaymentStatus::Failed;
    }

    /**
     * Determine whether this payment has been partially or fully refunded.
     *
     * PayRex sets `refunded` to true for both partial and full refunds. Use
     * isFullyRefunded() or isPartiallyRefunded() to distinguish them.
     */
    public function isRefunded(): bool
    {
        return $this->refunded === true || ($this->amountRefunded ?? 0) > 0;
    }

    public function isFullyRefunded(): bool
    {
        if ($this->amount === null || $this->amount <= 0) {
            return false;
        }

        return ($this->amountRefunded ?? 0) >= $this->amount;
    }

    /**
     * Determine whether this payment has been partially refunded with a remaining balance.
     */
    public function isPartiallyRefunded(): bool
    {
        if (($this->amountRefunded ?? 0) <= 0) {
            return false;
        }

        return $this->amount === null || $this->amountRefunded < $this->amount;
    }

    /**
     * Get the remaining amount in centavos that can still be refunded.
     *
     * The payment method is not checked: PayRex's refund guide says that QR Ph payments cannot be refunded.
     */
    public function refundableAmount(): int
    {
        if (! $this->isPaid() || $this->amount === null || $this->amount <= 0) {
            return 0;
        }

        if ($this->amountRefunded !== null) {
            return max(0, $this->amount - max(0, $this->amountRefunded));
        }

        if ($this->refunded === true) {
            return 0;
        }

        return $this->amount;
    }

    public function paymentMethodType(): ?PaymentMethodType
    {
        return $this->paymentMethod?->type;
    }

    public function card(): ?CardDetails
    {
        return $this->paymentMethod?->card;
    }

    public function qrph(): ?QrPhDetails
    {
        return $this->paymentMethod?->qrph;
    }

    /**
     * Get the typed custom fields submitted on a PayRex Page session.
     *
     * @return list<PageSessionCustomField>
     */
    public function pageSessionCustomFields(): array
    {
        return self::castList($this->pageSession, 'custom_fields', PageSessionCustomField::class);
    }

    /**
     * Get the typed line items purchased through a PayRex Page storefront session.
     *
     * @return list<PageSessionLineItem>
     */
    public function pageSessionLineItems(): array
    {
        return self::castList($this->pageSession, 'line_items', PageSessionLineItem::class);
    }
}
