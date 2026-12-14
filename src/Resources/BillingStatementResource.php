<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use DateTimeInterface;
use Illuminate\Support\LazyCollection;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;

/**
 * @phpstan-import-type PaymentSettingsInput from PaymentSettings
 */
final class BillingStatementResource extends ApiResource
{
    protected function resourceUri(): string
    {
        return '/billing_statements';
    }

    /**
     * Create a new billing statement for a customer.
     *
     * `setup_future_usage` is not in PayRex's API reference and has no named
     * argument: pass it in $params. PayRex accepts only `on_session` for it,
     * and only on create.
     *
     * @param  PaymentSettings|PaymentSettingsInput|null  $paymentSettings
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        Customer|string $customerId,
        ?string $currency = null,
        ?string $description = null,
        BillingDetailsCollection|string|null $billingDetailsCollection = null,
        PaymentSettings|array|null $paymentSettings = null,
        ?array $metadata = null,
        array $params = [],
    ): BillingStatement {
        return $this->requestResource(BillingStatement::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'customer_id' => $this->resolveId($customerId),
            'currency' => $currency,
            'description' => $description,
            'billing_details_collection' => $billingDetailsCollection,
            'payment_settings' => $paymentSettings,
            'metadata' => $metadata,
        ])));
    }

    /**
     * List billing statements.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<BillingStatement>
     *
     * @throws PayrexException
     */
    public function list(
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(BillingStatement::class, $this->resourceUri(), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
        ]));
    }

    /**
     * Get a page of billing statements as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<BillingStatement>
     *
     * @throws PayrexException
     */
    public function paginate(
        int $perPage = 10,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(BillingStatement::class, $this->resourceUri(), $perPage, $params, $options);
    }

    /**
     * Iterate over every billing statement, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazy() is called.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, BillingStatement>
     */
    public function lazy(
        int $chunkSize = 100,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(BillingStatement::class, $this->resourceUri(), $chunkSize, $params);
    }

    /**
     * Retrieve a billing statement by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(BillingStatement|string $id): BillingStatement
    {
        return $this->requestResource(BillingStatement::class, 'GET', $this->path($id));
    }

    /**
     * Update a billing statement.
     *
     * @param  PaymentSettings|PaymentSettingsInput|null  $paymentSettings
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        BillingStatement|string $id,
        Customer|string|null $customerId = null,
        ?string $description = null,
        DateTimeInterface|int|null $dueAt = null,
        BillingDetailsCollection|string|null $billingDetailsCollection = null,
        PaymentSettings|array|null $paymentSettings = null,
        ?array $metadata = null,
        array $params = [],
    ): BillingStatement {
        return $this->requestResource(BillingStatement::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'customer_id' => $this->resolveNullableId($customerId),
            'description' => $description,
            'due_at' => $dueAt,
            'billing_details_collection' => $billingDetailsCollection,
            'payment_settings' => $paymentSettings,
            'metadata' => $metadata,
        ]));
    }

    /**
     * Delete a billing statement.
     *
     * @throws PayrexException
     */
    public function delete(BillingStatement|string $id): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($id));
    }

    /**
     * Finalize a draft billing statement, which locks it and gives it a payment link.
     *
     * Add a line item and set the due date with update() first.
     *
     * @throws PayrexException
     */
    public function finalize(BillingStatement|string $id): BillingStatement
    {
        return $this->requestResource(BillingStatement::class, 'POST', $this->path($id, 'finalize'));
    }

    /**
     * Void a billing statement.
     *
     * @throws PayrexException
     */
    public function void(BillingStatement|string $id): BillingStatement
    {
        return $this->requestResource(BillingStatement::class, 'POST', $this->path($id, 'void'));
    }

    /**
     * Mark a billing statement as uncollectible.
     *
     * @throws PayrexException
     */
    public function markUncollectible(BillingStatement|string $id): BillingStatement
    {
        return $this->requestResource(BillingStatement::class, 'POST', $this->path($id, 'mark_uncollectible'));
    }

    /**
     * Send a billing statement to the customer via email.
     *
     * The PayRex API documents this endpoint as returning a billing
     * statement resource, but currently returns an empty response.
     * When the response is empty, the method falls back to a retrieve
     * call, so it always returns the BillingStatement. If that call fails,
     * an UnexpectedResponseException says that the email was sent already.
     * Payrex::fake() answers with the statement, so it records one request.
     *
     * @throws PayrexException
     */
    public function send(BillingStatement|string $id): BillingStatement
    {
        $uri = $this->path($id, 'send');
        $response = $this->transport->request('POST', $uri);

        if ($response === []) {
            try {
                return $this->retrieve($id);
            } catch (PayrexException $exception) {
                throw UnexpectedResponseException::forSentBillingStatement($this->resolveId($id), $exception);
            }
        }

        return $this->hydrate(BillingStatement::class, $response, 'POST', $uri);
    }
}
