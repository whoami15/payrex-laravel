<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;

final readonly class BillingStatement extends PayrexObject
{
    /**
     * Create a new billing statement instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<BillingStatementLineItem>  $lineItems
     */
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?string $currency = null,
        public ?string $customerId = null,
        public ?BillingStatementStatus $status = null,
        public ?string $description = null,
        public ?string $billingStatementUrl = null,
        public ?BillingDetailsCollection $billingDetailsCollection = null,
        public ?string $billingStatementMerchantName = null,
        public ?string $billingStatementNumber = null,
        public ?CarbonImmutable $dueAt = null,
        public ?CarbonImmutable $finalizedAt = null,
        public ?string $statementDescriptor = null,
        public array $lineItems = [],
        public ?Customer $customer = null,
        public ?PaymentIntent $paymentIntent = null,
        public ?string $paymentIntentId = null,
        public ?PaymentSettings $paymentSettings = null,
        public ?string $setupFutureUsage = null,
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
            customerId: self::castRelationId($attributes, 'customer'),
            status: self::castEnum($attributes, 'status', BillingStatementStatus::class),
            description: self::castString($attributes, 'description'),
            billingStatementUrl: self::castString($attributes, 'billing_statement_url'),
            billingDetailsCollection: self::castEnum($attributes, 'billing_details_collection', BillingDetailsCollection::class),
            billingStatementMerchantName: self::castString($attributes, 'billing_statement_merchant_name'),
            billingStatementNumber: self::castString($attributes, 'billing_statement_number'),
            dueAt: self::castTimestamp($attributes, 'due_at'),
            finalizedAt: self::castTimestamp($attributes, 'finalized_at'),
            statementDescriptor: self::castString($attributes, 'statement_descriptor'),
            lineItems: self::castResources($attributes, 'line_items', BillingStatementLineItem::class),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            paymentIntent: self::castRelation($attributes, 'payment_intent', PaymentIntent::class),
            paymentIntentId: self::castRelationId($attributes, 'payment_intent'),
            paymentSettings: self::castObject($attributes, 'payment_settings', PaymentSettings::class),
            setupFutureUsage: self::castString($attributes, 'setup_future_usage'),
        );
    }
}
