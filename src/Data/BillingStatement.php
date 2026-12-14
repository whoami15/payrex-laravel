<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\Support\Amount;
use LogicException;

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
        public ?string $merchantId = null,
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
            billingStatementUrl: self::castString($attributes, 'billing_statement_url') ?? self::castString($attributes, 'url'),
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
            merchantId: self::castString($attributes, 'merchant_id'),
        );
    }

    /**
     * Send the customer to this billing statement's PayRex-hosted payment page; return it from a controller.
     *
     * Works for regular requests and Inertia visits alike. Throws a
     * LogicException when PayRex returned the statement without a URL (for example a draft).
     */
    public function redirect(): PayrexRedirect
    {
        if ($this->billingStatementUrl === null || trim($this->billingStatementUrl) === '') {
            throw new LogicException("Billing statement [{$this->id}] has no URL to redirect to.");
        }

        return new PayrexRedirect($this->billingStatementUrl);
    }

    /**
     * Determine whether this billing statement is still a draft.
     */
    public function isDraft(): bool
    {
        return $this->status === BillingStatementStatus::Draft;
    }

    /**
     * Determine whether this billing statement is finalized and awaiting payment.
     */
    public function isOpen(): bool
    {
        return $this->status === BillingStatementStatus::Open;
    }

    /**
     * Determine whether this billing statement has been paid.
     */
    public function isPaid(): bool
    {
        return $this->status === BillingStatementStatus::Paid;
    }

    /**
     * Determine whether this billing statement has been voided.
     */
    public function isVoid(): bool
    {
        return $this->status === BillingStatementStatus::Void;
    }

    /**
     * Determine whether this billing statement has been marked uncollectible.
     */
    public function isUncollectible(): bool
    {
        return $this->status === BillingStatementStatus::Uncollectible;
    }

    /**
     * Determine whether this billing statement is open and past its due date.
     */
    public function isOverdue(): bool
    {
        return $this->status === BillingStatementStatus::Open
            && $this->dueAt !== null
            && $this->dueAt->isPast();
    }

    /**
     * Determine whether this billing statement is a draft that can be finalized.
     */
    public function canBeFinalized(): bool
    {
        return $this->isDraft();
    }

    /**
     * Determine whether this billing statement is in a status PayRex allows voiding (open or uncollectible).
     */
    public function canBeVoided(): bool
    {
        return $this->isOpen() || $this->isUncollectible();
    }

    /**
     * Determine whether this billing statement is in a status PayRex allows marking uncollectible (open or void).
     */
    public function canBeMarkedUncollectible(): bool
    {
        return $this->isOpen() || $this->isVoid();
    }

    /**
     * Format the billing statement total amount for display, or null when unset.
     */
    public function formattedAmount(): ?string
    {
        return $this->amount === null ? null : Amount::format($this->amount, $this->currency ?? 'PHP');
    }
}
