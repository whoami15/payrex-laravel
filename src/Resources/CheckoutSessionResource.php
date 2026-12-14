<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use DateTimeInterface;
use Illuminate\Support\LazyCollection;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class CheckoutSessionResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/checkout_sessions';
    }

    /**
     * Create a new checkout session.
     *
     * `statementDescriptor` is not in PayRex's API reference, but PayRex
     * accepts it and validates its length.
     *
     * @param  array<int, array{name: string, amount: int, quantity: int, description?: string, image?: string}>  $lineItems
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  PaymentMethodOptions|array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        array $lineItems,
        string $successUrl,
        string $cancelUrl,
        ?string $currency = null,
        ?array $paymentMethods = null,
        Customer|string|null $customerId = null,
        ?string $customerReferenceId = null,
        ?string $description = null,
        DateTimeInterface|int|null $expiresAt = null,
        BillingDetailsCollection|string|null $billingDetailsCollection = null,
        SubmitType|string|null $submitType = null,
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
        ?array $metadata = null,
        ?string $statementDescriptor = null,
        array $params = [],
    ): CheckoutSession {
        return $this->requestResource(CheckoutSession::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'line_items' => $lineItems,
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
            'currency' => $currency,
            'payment_methods' => $paymentMethods,
            'customer_id' => $this->resolveNullableId($customerId),
            'customer_reference_id' => $customerReferenceId,
            'description' => $description,
            'expires_at' => $expiresAt,
            'billing_details_collection' => $billingDetailsCollection,
            'submit_type' => $submitType,
            'payment_method_options' => $paymentMethodOptions,
            'metadata' => $metadata,
            'statement_descriptor' => $statementDescriptor,
        ])));
    }

    /**
     * List checkout sessions, newest first.
     *
     * This endpoint is not in PayRex's API reference and may change.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<CheckoutSession>
     *
     * @throws PayrexException
     */
    public function list(
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(CheckoutSession::class, $this->resourceUri(), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
        ]));
    }

    /**
     * Get a page of checkout sessions as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * This endpoint is not in PayRex's API reference and may change.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<CheckoutSession>
     *
     * @throws PayrexException
     */
    public function paginate(
        int $perPage = 10,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(CheckoutSession::class, $this->resourceUri(), $perPage, $params, $options);
    }

    /**
     * Iterate over every checkout session, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * This endpoint is not in PayRex's API reference and may change.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazy() is called.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, CheckoutSession>
     */
    public function lazy(
        int $chunkSize = 100,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(CheckoutSession::class, $this->resourceUri(), $chunkSize, $params);
    }

    /**
     * Retrieve a checkout session by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(CheckoutSession|string $id): CheckoutSession
    {
        return $this->requestResource(CheckoutSession::class, 'GET', $this->path($id));
    }

    /**
     * Expire a checkout session.
     *
     * @throws PayrexException
     */
    public function expire(CheckoutSession|string $id): CheckoutSession
    {
        return $this->requestResource(CheckoutSession::class, 'POST', $this->path($id, 'expire'));
    }
}
