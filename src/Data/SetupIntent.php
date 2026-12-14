<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;

final readonly class SetupIntent extends PayrexObject
{
    /**
     * Create a new setup intent instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes,
        public ?string $clientSecret = null,
        public ?string $description = null,
        public ?string $paymentMethodId = null,
        public ?string $returnUrl = null,
        public ?SetupIntentStatus $status = null,
        public ?SetupIntentUsage $usage = null,
        public array $paymentMethods = [],
        public ?NextAction $nextAction = null,
        public ?Customer $customer = null,
        public ?string $customerId = null,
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
            clientSecret: self::castString($attributes, 'client_secret'),
            description: self::castString($attributes, 'description'),
            paymentMethodId: self::castString($attributes, 'payment_method_id'),
            returnUrl: self::castString($attributes, 'return_url'),
            status: self::castEnum($attributes, 'status', SetupIntentStatus::class),
            usage: self::castEnum($attributes, 'usage', SetupIntentUsage::class),
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            nextAction: self::castObject($attributes, 'next_action', NextAction::class),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
        );
    }

    /**
     * Determine whether this setup intent succeeded and saved the payment method.
     */
    public function isSucceeded(): bool
    {
        return $this->status === SetupIntentStatus::Succeeded;
    }

    /**
     * Determine whether this setup intent has been canceled.
     */
    public function isCanceled(): bool
    {
        return $this->status === SetupIntentStatus::Canceled;
    }

    /**
     * Determine whether this setup intent is still processing.
     */
    public function isProcessing(): bool
    {
        return $this->status === SetupIntentStatus::Processing;
    }

    /**
     * Determine whether this setup intent is waiting for a payment method to be attached.
     */
    public function isAwaitingPaymentMethod(): bool
    {
        return $this->status === SetupIntentStatus::AwaitingPaymentMethod;
    }

    /**
     * Determine whether this setup intent requires customer authentication or redirect.
     */
    public function requiresAction(): bool
    {
        return in_array($this->status, [
            SetupIntentStatus::AwaitingAction,
            SetupIntentStatus::AwaitingNextAction,
        ], true);
    }

    /**
     * Determine whether this setup intent is in a status PayRex allows canceling.
     */
    public function canBeCanceled(): bool
    {
        return $this->isAwaitingPaymentMethod() || $this->requiresAction();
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
}
