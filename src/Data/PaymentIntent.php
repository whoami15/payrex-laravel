<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Support\Amount;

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

    /**
     * Determine whether this payment intent succeeded.
     */
    public function isSucceeded(): bool
    {
        return $this->status === PaymentIntentStatus::Succeeded;
    }

    /**
     * Determine whether this payment intent has been canceled.
     */
    public function isCanceled(): bool
    {
        return $this->status === PaymentIntentStatus::Canceled;
    }

    /**
     * Determine whether this payment intent is authorized and waiting to be captured.
     */
    public function isAwaitingCapture(): bool
    {
        return $this->status === PaymentIntentStatus::AwaitingCapture;
    }

    /**
     * Determine whether this payment intent is still processing.
     */
    public function isProcessing(): bool
    {
        return $this->status === PaymentIntentStatus::Processing;
    }

    /**
     * Determine whether this payment intent is waiting for a payment method to be attached.
     */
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
     * Determine whether this payment intent is configured for manual (hold-then-capture) card capture.
     */
    public function isManualCapture(): bool
    {
        return $this->paymentMethodOptions?->card?->captureType === CaptureType::Manual;
    }

    /**
     * Determine whether the last payment attempt recorded a failure error.
     */
    public function hasFailed(): bool
    {
        return $this->lastPaymentError !== null;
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
     * Get the redirect URL from the next action when present.
     */
    public function nextActionUrl(): ?string
    {
        return $this->nextAction?->redirectUrl;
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

    /**
     * Format the payment intent amount for display, or null when unset.
     */
    public function formattedAmount(): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $this->currency ?? 'PHP');
    }

    /**
     * Format the received amount for display, or null when unset.
     */
    public function formattedAmountReceived(): ?string
    {
        return $this->amountReceived === null ? null : Amount::format($this->amountReceived, $this->currency ?? 'PHP');
    }

    /**
     * Format the capturable amount for display, or null when unset.
     */
    public function formattedAmountCapturable(): ?string
    {
        return $this->amountCapturable === null ? null : Amount::format($this->amountCapturable, $this->currency ?? 'PHP');
    }
}
