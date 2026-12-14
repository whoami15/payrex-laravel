<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LogicException;

final readonly class CheckoutSession extends PayrexObject
{
    /**
     * @param  array<array-key, mixed>  $attributes
     * @param  list<CheckoutSessionLineItem>  $lineItems
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?string $clientSecret = null,
        public ?string $currency = null,
        public ?string $customerId = null,
        public ?Customer $customer = null,
        public ?string $customerReferenceId = null,
        public ?string $description = null,
        public ?CheckoutSessionStatus $status = null,
        public ?string $url = null,
        public array $lineItems = [],
        public ?string $successUrl = null,
        public ?string $cancelUrl = null,
        public ?PaymentIntent $paymentIntent = null,
        public ?string $paymentIntentId = null,
        public array $paymentMethods = [],
        public ?PaymentMethodOptions $paymentMethodOptions = null,
        public ?BillingDetailsCollection $billingDetailsCollection = null,
        public ?CaptureType $captureType = null,
        public ?string $submitType = null,
        public ?string $statementDescriptor = null,
        public ?CarbonImmutable $expiresAt = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            amount: self::castInt($attributes, 'amount'),
            clientSecret: self::castString($attributes, 'client_secret'),
            currency: self::castString($attributes, 'currency'),
            customerId: self::castRelationId($attributes, 'customer'),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerReferenceId: self::castString($attributes, 'customer_reference_id'),
            description: self::castString($attributes, 'description'),
            status: self::castEnum($attributes, 'status', CheckoutSessionStatus::class),
            url: self::castString($attributes, 'url'),
            lineItems: self::castResources($attributes, 'line_items', CheckoutSessionLineItem::class),
            successUrl: self::castString($attributes, 'success_url'),
            cancelUrl: self::castString($attributes, 'cancel_url'),
            paymentIntent: self::castRelation($attributes, 'payment_intent', PaymentIntent::class),
            paymentIntentId: self::castRelationId($attributes, 'payment_intent'),
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            paymentMethodOptions: self::castObject($attributes, 'payment_method_options', PaymentMethodOptions::class),
            billingDetailsCollection: self::castEnum($attributes, 'billing_details_collection', BillingDetailsCollection::class),
            captureType: self::castEnum($attributes, 'capture_type', CaptureType::class),
            submitType: self::castString($attributes, 'submit_type'),
            statementDescriptor: self::castString($attributes, 'statement_descriptor'),
            expiresAt: self::castTimestamp($attributes, 'expires_at'),
        );
    }

    /**
     * Send the customer to this checkout session's PayRex-hosted page; return it from a controller.
     *
     * Works for regular requests and Inertia visits alike. Throws a
     * LogicException when PayRex returned the session without a URL.
     */
    public function redirect(): PayrexRedirect
    {
        if ($this->url === null || trim($this->url) === '') {
            throw new LogicException("Checkout session [{$this->id}] has no URL to redirect to.");
        }

        return new PayrexRedirect($this->url);
    }

    /**
     * Determine whether this checkout session is active and open for payment.
     */
    public function isActive(): bool
    {
        return $this->status === CheckoutSessionStatus::Active;
    }

    public function isCompleted(): bool
    {
        return $this->status === CheckoutSessionStatus::Completed;
    }

    public function isExpired(): bool
    {
        return $this->status === CheckoutSessionStatus::Expired;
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
     * Get the total in centavos, which PayRex sends with the session's payment intent.
     */
    public function totalAmount(): ?int
    {
        return $this->amount ?? $this->paymentIntent?->amount;
    }
}
