<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentOrigin;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;

final readonly class Payment extends PayrexObject
{
    /**
     * Create a new payment instance.
     *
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
        );
    }
}
