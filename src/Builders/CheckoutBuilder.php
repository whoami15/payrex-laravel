<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use Carbon\CarbonImmutable;
use DateInterval;
use DateTimeInterface;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Resources\CheckoutSessionResource;

final class CheckoutBuilder extends PaymentBuilder
{
    /** @var list<array{name: string, amount: int, quantity: int, description?: string, image?: string}> */
    protected array $lineItems = [];

    protected ?string $successUrl = null;

    protected ?string $cancelUrl = null;

    protected ?string $customerReferenceId = null;

    protected DateTimeInterface|int|null $expiresAt = null;

    protected BillingDetailsCollection|string|null $billingDetailsCollection = null;

    protected SubmitType|string|null $submitType = null;

    /**
     * Create a new fluent checkout session builder.
     */
    public function __construct(
        protected readonly CheckoutSessionResource $checkoutSessions,
        PayrexClient $client,
    ) {
        parent::__construct($client);
    }

    /**
     * Add a line item to the checkout session (amount is in centavos).
     */
    public function item(
        string $name,
        int $amount,
        int $quantity = 1,
        ?string $description = null,
        ?string $image = null,
    ): self {
        $this->lineItems[] = $this->normalizeItem($name, $amount, $quantity, $description, $image);

        return $this;
    }

    /**
     * Set all line items for the checkout session (accepts an array or any iterable such as a Collection).
     *
     * Validates every item before replacing existing line items so a validation failure
     * never leaves the builder in a partially mutated state. Preserves any extra
     * PayRex line-item keys beyond the standard fields.
     *
     * @param  iterable<int, array{name: string, amount: int, quantity?: int, description?: string, image?: string}>  $lineItems
     */
    public function lineItems(iterable $lineItems): self
    {
        $validated = [];

        foreach ($lineItems as $item) {
            $validated[] = $this->normalizeLineItemInput($item);
        }

        $this->lineItems = $validated;

        return $this;
    }

    /**
     * Validate an untyped line item array passed to lineItems() before normalizing it.
     *
     * @return array{name: string, amount: int, quantity: int, description?: string, image?: string}
     */
    protected function normalizeLineItemInput(mixed $item): array
    {
        if (! is_array($item)) {
            throw new InvalidArgumentException('Each checkout line item must be an array with "name" and "amount".');
        }

        if (! array_key_exists('name', $item) || ! is_string($item['name'])) {
            throw new InvalidArgumentException('Each checkout line item must have a string "name".');
        }

        if (! array_key_exists('amount', $item) || ! is_int($item['amount'])) {
            throw new InvalidArgumentException('Each checkout line item must have an integer "amount" in centavos.');
        }

        $quantity = $item['quantity'] ?? 1;

        if (! is_int($quantity)) {
            throw new InvalidArgumentException('Checkout line item "quantity" must be an integer.');
        }

        $description = $item['description'] ?? null;

        if ($description !== null && ! is_string($description)) {
            throw new InvalidArgumentException('Checkout line item "description" must be a string or null.');
        }

        $image = $item['image'] ?? null;

        if ($image !== null && ! is_string($image)) {
            throw new InvalidArgumentException('Checkout line item "image" must be a string or null.');
        }

        $normalized = $this->normalizeItem(
            name: $item['name'],
            amount: $item['amount'],
            quantity: $quantity,
            description: $description,
            image: $image,
        );

        /** @var array{name: string, amount: int, quantity: int, description?: string, image?: string} $merged */
        $merged = array_replace($item, $normalized);

        return $merged;
    }

    /**
     * Set the URL PayRex redirects to after a successful payment.
     */
    public function successUrl(string $url): self
    {
        $this->successUrl = $url;

        return $this;
    }

    /**
     * Set the URL PayRex redirects to when the customer cancels checkout.
     */
    public function cancelUrl(string $url): self
    {
        $this->cancelUrl = $url;

        return $this;
    }

    /**
     * Set your own reference ID for the customer or order.
     */
    public function customerReferenceId(string $referenceId): self
    {
        $this->customerReferenceId = $referenceId;

        return $this;
    }

    /**
     * Set when the checkout session expires.
     */
    public function expiresAt(DateTimeInterface|int $expiresAt): self
    {
        $this->expiresAt = $expiresAt;

        return $this;
    }

    /**
     * Set the checkout session to expire after the given number of minutes or DateInterval from now.
     */
    public function expiresIn(DateInterval|int $minutes): self
    {
        $now = CarbonImmutable::now();

        if (is_int($minutes)) {
            if ($minutes < 1) {
                throw new InvalidArgumentException("Checkout session expiry duration must be at least 1 minute; {$minutes} given.");
            }

            $this->expiresAt = $now->addMinutes($minutes);

            return $this;
        }

        $expiresAt = $now->add($minutes);

        if ($expiresAt->lessThanOrEqualTo($now)) {
            throw new InvalidArgumentException('Checkout session expiry interval must be in the future.');
        }

        $this->expiresAt = $expiresAt;

        return $this;
    }

    /**
     * Set whether PayRex collects billing details on the checkout page.
     */
    public function billingDetailsCollection(BillingDetailsCollection|string $collection): self
    {
        $this->billingDetailsCollection = $collection;

        return $this;
    }

    /**
     * Set the checkout submit button label type.
     */
    public function submitType(SubmitType|string $submitType): self
    {
        $this->submitType = $submitType;

        return $this;
    }

    /**
     * Get the current builder state as a PayRex payload array without sending any API requests.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_replace(
            $this->params,
            array_filter([
                'line_items' => $this->lineItems !== [] ? $this->lineItems : null,
                'success_url' => $this->successUrl,
                'cancel_url' => $this->cancelUrl,
                'currency' => $this->currency,
                'payment_methods' => $this->paymentMethods,
                'customer_id' => $this->customerIdForArray(),
                'customer_reference_id' => $this->customerReferenceId,
                'description' => $this->description,
                'expires_at' => $this->expiresAt,
                'billing_details_collection' => $this->billingDetailsCollection,
                'submit_type' => $this->submitType,
                'payment_method_options' => $this->resolvedPaymentMethodOptions(),
                'metadata' => $this->resolvedMetadata(),
                'statement_descriptor' => $this->statementDescriptor,
            ], fn (mixed $value): bool => $value !== null),
        );
    }

    /**
     * Create the checkout session in PayRex.
     *
     * @throws PayrexException
     */
    public function create(): CheckoutSession
    {
        if ($this->lineItems === []) {
            throw new InvalidArgumentException('Add at least one line item with item() or lineItems() before creating a checkout session.');
        }

        if ($this->successUrl === null || trim($this->successUrl) === '') {
            throw new InvalidArgumentException('Set a success URL with successUrl() before creating a checkout session.');
        }

        if ($this->cancelUrl === null || trim($this->cancelUrl) === '') {
            throw new InvalidArgumentException('Set a cancel URL with cancelUrl() before creating a checkout session.');
        }

        return $this->checkoutSessions->create(
            lineItems: $this->lineItems,
            successUrl: $this->successUrl,
            cancelUrl: $this->cancelUrl,
            currency: $this->currency,
            paymentMethods: $this->paymentMethods,
            customerId: $this->resolveCustomerId(),
            customerReferenceId: $this->customerReferenceId,
            description: $this->description,
            expiresAt: $this->expiresAt,
            billingDetailsCollection: $this->billingDetailsCollection,
            submitType: $this->submitType,
            paymentMethodOptions: $this->resolvedPaymentMethodOptions(),
            metadata: $this->resolvedMetadata(),
            statementDescriptor: $this->statementDescriptor,
            params: $this->params,
        );
    }

    /**
     * Create the checkout session and return a PayrexRedirect response for browsers and Inertia visits.
     *
     * @throws PayrexException
     */
    public function redirect(): PayrexRedirect
    {
        return $this->create()->redirect();
    }

    /**
     * Validate and normalize a checkout line item before storing it on the builder.
     *
     * @return array{name: string, amount: int, quantity: int, description?: string, image?: string}
     */
    protected function normalizeItem(
        string $name,
        int $amount,
        int $quantity = 1,
        ?string $description = null,
        ?string $image = null,
    ): array {
        if (trim($name) === '') {
            throw new InvalidArgumentException('Checkout line item name cannot be empty.');
        }

        if ($amount < 0) {
            throw new InvalidArgumentException("Checkout line item amount must be non-negative; {$amount} given.");
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException("Checkout line item quantity must be at least 1; {$quantity} given.");
        }

        $item = [
            'name' => $name,
            'amount' => $amount,
            'quantity' => $quantity,
        ];

        if ($description !== null) {
            $item['description'] = $description;
        }

        if ($image !== null) {
            $item['image'] = $image;
        }

        return $item;
    }
}
