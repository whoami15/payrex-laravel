<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class BillingStatementLineItemResource extends ApiResource
{
    protected function resourceUri(): string
    {
        return '/billing_statement_line_items';
    }

    /**
     * Add a line item to a billing statement.
     *
     * @param  int  $unitPrice  In centavos; a float is refused
     * @param  int  $quantity  A fraction is refused
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        BillingStatement|string $billingStatementId,
        string $description,
        int|float $unitPrice,
        int|float $quantity,
        array $params = [],
    ): BillingStatementLineItem {
        return $this->requestResource(BillingStatementLineItem::class, 'POST', $this->resourceUri(), $this->mergeNamed($params, [
            'billing_statement_id' => $this->resolveId($billingStatementId),
            'description' => $description,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
        ]));
    }

    /**
     * Retrieve a billing statement line item by ID.
     *
     * This endpoint is implemented by the official PayRex SDKs, though it is
     * currently omitted from the API reference.
     *
     * @throws PayrexException
     */
    public function retrieve(BillingStatementLineItem|string $id): BillingStatementLineItem
    {
        return $this->requestResource(BillingStatementLineItem::class, 'GET', $this->path($id));
    }

    /**
     * Update a billing statement line item.
     *
     * @param  int|null  $unitPrice  In centavos; a float is refused
     * @param  int|null  $quantity  A fraction is refused
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        BillingStatementLineItem|string $id,
        ?string $description = null,
        int|float|null $unitPrice = null,
        int|float|null $quantity = null,
        array $params = [],
    ): BillingStatementLineItem {
        return $this->requestResource(BillingStatementLineItem::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'description' => $description,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
        ]));
    }

    /**
     * Delete a billing statement line item.
     *
     * @throws PayrexException
     */
    public function delete(BillingStatementLineItem|string $id): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($id));
    }
}
