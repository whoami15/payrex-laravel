<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use Illuminate\Support\LazyCollection;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class CustomerResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/customers';
    }

    /**
     * Create a new customer.
     *
     * PayRex's Customer `billing_details` accepts `phone` and `address` (customer
     * `name` and `email` are sent as top-level parameters).
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        string $name,
        string $email,
        ?string $currency = null,
        BillingDetails|array|null $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        return $this->requestResource(Customer::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'name' => $name,
            'email' => $email,
            'currency' => $currency,
            'billing_details' => $billingDetails,
            'billing_statement_prefix' => $billingStatementPrefix,
            'next_billing_statement_sequence_number' => $nextBillingStatementSequenceNumber,
            'metadata' => $metadata,
        ])));
    }

    /**
     * List customers, newest first.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<Customer>
     *
     * @throws PayrexException
     */
    public function list(
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        ?string $email = null,
        ?string $name = null,
        ?array $metadata = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(Customer::class, $this->resourceUri(), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
            'email' => $email,
            'name' => $name,
            'metadata' => $metadata,
        ]));
    }

    /**
     * Get a page of customers as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<Customer>
     *
     * @throws PayrexException
     */
    public function paginate(
        int $perPage = 10,
        ?string $email = null,
        ?string $name = null,
        ?array $metadata = null,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(Customer::class, $this->resourceUri(), $perPage, $this->mergeNamed($params, [
            'email' => $email,
            'name' => $name,
            'metadata' => $metadata,
        ]), $options);
    }

    /**
     * Iterate over every customer, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazy() is called.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, Customer>
     */
    public function lazy(
        int $chunkSize = 100,
        ?string $email = null,
        ?string $name = null,
        ?array $metadata = null,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(Customer::class, $this->resourceUri(), $chunkSize, $this->mergeNamed($params, [
            'email' => $email,
            'name' => $name,
            'metadata' => $metadata,
        ]));
    }

    /**
     * Retrieve a customer by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(Customer|string $id): Customer
    {
        return $this->requestResource(Customer::class, 'GET', $this->path($id));
    }

    /**
     * Update a customer.
     *
     * PayRex's Customer `billing_details` accepts `phone` and `address` (customer
     * `name` and `email` are sent as top-level parameters).
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        Customer|string $id,
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        BillingDetails|array|null $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        return $this->requestResource(Customer::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'name' => $name,
            'email' => $email,
            'currency' => $currency,
            'billing_details' => $billingDetails,
            'billing_statement_prefix' => $billingStatementPrefix,
            'next_billing_statement_sequence_number' => $nextBillingStatementSequenceNumber,
            'metadata' => $metadata,
        ]));
    }

    /**
     * Delete a customer.
     *
     * @throws PayrexException
     */
    public function delete(Customer|string $id): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($id));
    }

    /**
     * List the saved payment methods of a customer.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<PaymentMethod>
     *
     * @throws PayrexException
     */
    public function paymentMethods(
        Customer|string $customerId,
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(PaymentMethod::class, $this->path($customerId, 'payment_methods'), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
        ]));
    }

    /**
     * Get a page of a customer's saved payment methods as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<PaymentMethod>
     *
     * @throws PayrexException
     */
    public function paginatePaymentMethods(
        Customer|string $customerId,
        int $perPage = 10,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(PaymentMethod::class, $this->path($customerId, 'payment_methods'), $perPage, $params, $options);
    }

    /**
     * Iterate over every saved payment method of a customer, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazyPaymentMethods() is called.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, PaymentMethod>
     */
    public function lazyPaymentMethods(
        Customer|string $customerId,
        int $chunkSize = 100,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(PaymentMethod::class, $this->path($customerId, 'payment_methods'), $chunkSize, $params);
    }

    /**
     * Delete a saved payment method of a customer.
     *
     * @throws PayrexException
     */
    public function deletePaymentMethod(Customer|string $customerId, PaymentMethod|string $paymentMethodId): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($customerId, 'payment_methods', $paymentMethodId));
    }
}
