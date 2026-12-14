<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use DateTimeInterface;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Resources\CheckoutSessionResource;
use LegionHQ\LaravelPayrex\Support\Amount;
use LegionHQ\LaravelPayrex\Support\Integer;

final class CheckoutBuilder extends PaymentBuilder
{
    /** @var list<array{name: string, amount: int, quantity: int, description?: string, image?: string}> */
    protected array $lineItems = [];

    protected string $successUrl = '';

    protected string $cancelUrl = '';

    public function __construct(
        protected readonly CheckoutSessionResource $checkoutSessions,
        PayrexClient $client,
    ) {
        parent::__construct($client);
    }

    /**
     * Add a line item.
     *
     * @param  int  $amount  In centavos; a float is refused
     * @param  int  $quantity  A fraction is refused
     */
    public function item(
        string $name,
        int|float $amount,
        int|float $quantity = 1,
        ?string $description = null,
        ?string $image = null,
    ): self {
        $this->lineItems[] = $this->lineItem(compact('name', 'amount', 'quantity', 'description', 'image'));

        return $this;
    }

    /**
     * Replace all line items. A quantity left out is 1, and other fields PayRex accepts are sent as given.
     *
     * @param  iterable<int, array{name: string, amount: int, quantity?: int, description?: string|null, image?: string|null}>  $lineItems
     */
    public function lineItems(iterable $lineItems): self
    {
        $this->lineItems = array_map($this->lineItem(...), iterator_to_array($lineItems, false));

        return $this;
    }

    /**
     * Set the page the customer returns to after paying.
     */
    public function successUrl(string $url): self
    {
        $this->successUrl = $url;

        return $this;
    }

    /**
     * Set the page the customer returns to without paying.
     */
    public function cancelUrl(string $url): self
    {
        $this->cancelUrl = $url;

        return $this;
    }

    /**
     * Set your own reference for the customer or the order.
     */
    public function customerReferenceId(string $referenceId): self
    {
        return $this->withParam('customer_reference_id', $referenceId);
    }

    public function expiresAt(DateTimeInterface|int $expiresAt): self
    {
        return $this->withParam('expires_at', $expiresAt);
    }

    /**
     * Set whether the checkout page always asks for billing details.
     */
    public function billingDetailsCollection(BillingDetailsCollection|string $collection): self
    {
        return $this->withParam('billing_details_collection', $collection);
    }

    /**
     * @throws PayrexException
     */
    public function create(): CheckoutSession
    {
        if ($this->lineItems === []) {
            throw new InvalidArgumentException('Add at least one line item with item() or lineItems() before creating a checkout session.');
        }

        if (trim($this->successUrl) === '') {
            throw new InvalidArgumentException('Set a success URL with successUrl() before creating a checkout session.');
        }

        if (trim($this->cancelUrl) === '') {
            throw new InvalidArgumentException('Set a cancel URL with cancelUrl() before creating a checkout session.');
        }

        return $this->checkoutSessions->create(
            $this->lineItems,
            $this->successUrl,
            $this->cancelUrl,
            customerId: $this->resolveCustomerId(),
            params: $this->params,
        );
    }

    /**
     * Create the session and send the customer to its page, from a browser or an Inertia visit.
     *
     * @throws PayrexException
     */
    public function redirect(): PayrexRedirect
    {
        return $this->create()->redirect();
    }

    protected function parameters(): array
    {
        return [
            ...$this->params,
            ...array_filter([
                'line_items' => $this->lineItems,
                'success_url' => $this->successUrl,
                'cancel_url' => $this->cancelUrl,
            ]),
        ];
    }

    /**
     * @param  array{name: string, amount: int|float|string, quantity?: int|float|string|null, description?: string|null, image?: string|null}  $lineItem
     * @return array{name: string, amount: int, quantity: int, description?: string, image?: string}
     */
    protected function lineItem(array $lineItem): array
    {
        $amount = Amount::centavos($lineItem['amount']);
        $quantity = Integer::quantity($lineItem['quantity'] ?? 1);

        if (trim($lineItem['name']) === '') {
            throw new InvalidArgumentException('Checkout line item name cannot be empty.');
        }

        if ($amount < 0) {
            throw new InvalidArgumentException("Checkout line item amount must be non-negative; {$amount} given.");
        }

        if ($quantity < 1) {
            throw new InvalidArgumentException("Checkout line item quantity must be at least 1; {$quantity} given.");
        }

        return array_filter(
            [...$lineItem, 'amount' => $amount, 'quantity' => $quantity],
            fn (mixed $value): bool => $value !== null,
        );
    }
}
