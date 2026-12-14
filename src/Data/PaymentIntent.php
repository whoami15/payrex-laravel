<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;

final readonly class PaymentIntent extends PayrexObject
{
    /**
     * Create a new payment intent instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?int $amountReceived = null,
        public ?int $amountCapturable = null,
        public ?string $clientSecret = null,
        public ?string $currency = null,
        public ?string $description = null,
        public ?PaymentError $lastPaymentError = null,
        public ?Payment $latestPayment = null,
        public ?string $latestPaymentId = null,
        public ?NextAction $nextAction = null,
        public ?PaymentMethodOptions $paymentMethodOptions = null,
        public array $paymentMethods = [],
        public ?string $statementDescriptor = null,
        public ?PaymentIntentStatus $status = null,
        public ?string $paymentMethodId = null,
        public ?CarbonImmutable $captureBeforeAt = null,
        public ?Customer $customer = null,
        public ?string $customerId = null,
        public ?string $returnUrl = null,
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
            amountReceived: self::castInt($attributes, 'amount_received'),
            amountCapturable: self::castInt($attributes, 'amount_capturable'),
            clientSecret: self::castString($attributes, 'client_secret'),
            currency: self::castString($attributes, 'currency'),
            description: self::castString($attributes, 'description'),
            lastPaymentError: self::castObject($attributes, 'last_payment_error', PaymentError::class),
            latestPayment: self::castRelation($attributes, 'latest_payment', Payment::class),
            latestPaymentId: self::castRelationId($attributes, 'latest_payment'),
            nextAction: self::castObject($attributes, 'next_action', NextAction::class),
            paymentMethodOptions: self::castObject($attributes, 'payment_method_options', PaymentMethodOptions::class),
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            statementDescriptor: self::castString($attributes, 'statement_descriptor'),
            status: self::castEnum($attributes, 'status', PaymentIntentStatus::class),
            paymentMethodId: self::castString($attributes, 'payment_method_id'),
            captureBeforeAt: self::castTimestamp($attributes, 'capture_before_at'),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
            returnUrl: self::castString($attributes, 'return_url'),
        );
    }
}
