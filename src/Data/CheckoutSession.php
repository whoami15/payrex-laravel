<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LogicException;

final readonly class CheckoutSession extends PayrexObject
{
    /**
     * Create a new checkout session instance.
     *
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
        public ?SubmitType $submitType = null,
        public ?string $statementDescriptor = null,
        public ?CarbonImmutable $expiresAt = null,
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
            submitType: self::castEnum($attributes, 'submit_type', SubmitType::class),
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
        if ($this->url === null) {
            throw new LogicException("Checkout session [{$this->id}] has no URL to redirect to.");
        }

        return new PayrexRedirect($this->url);
    }
}
