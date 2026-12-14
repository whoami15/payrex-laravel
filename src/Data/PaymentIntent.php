<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

final readonly class PaymentIntent extends PayrexObject
{
    /**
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

    public function isSucceeded(): bool
    {
        return $this->status === PaymentIntentStatus::Succeeded;
    }

    public function isCanceled(): bool
    {
        return $this->status === PaymentIntentStatus::Canceled;
    }

    public function isAwaitingCapture(): bool
    {
        return $this->status === PaymentIntentStatus::AwaitingCapture;
    }

    public function isProcessing(): bool
    {
        return $this->status === PaymentIntentStatus::Processing;
    }

    public function isAwaitingPaymentMethod(): bool
    {
        return $this->status === PaymentIntentStatus::AwaitingPaymentMethod;
    }

    /**
     * Determine whether this payment intent requires a customer action (such as 3DS or wallet redirect).
     */
    public function requiresAction(): bool
    {
        return $this->status === PaymentIntentStatus::AwaitingNextAction;
    }

    /**
     * Determine whether the last payment attempt failed and the intent waits for another one.
     *
     * The status counts too, because lastPaymentError can still hold an earlier attempt's error after a later one succeeds.
     */
    public function hasFailed(): bool
    {
        return $this->isAwaitingPaymentMethod() && $this->lastPaymentError !== null;
    }

    /**
     * Determine whether this payment intent can currently be captured (authorized, positive balance, within capture deadline).
     */
    public function canBeCaptured(): bool
    {
        if (! $this->isAwaitingCapture() || ($this->amountCapturable ?? 0) <= 0) {
            return false;
        }

        return $this->captureBeforeAt === null || $this->captureBeforeAt->isFuture();
    }

    /**
     * Determine whether this payment intent is in a status PayRex allows canceling.
     */
    public function canBeCanceled(): bool
    {
        return $this->isAwaitingPaymentMethod() || $this->isAwaitingCapture();
    }

    /**
     * Get the recognized payment method types as enum cases.
     *
     * @return list<PaymentMethodType>
     */
    public function paymentMethodTypes(): array
    {
        return self::mapEnums($this->paymentMethods, PaymentMethodType::class);
    }
}
