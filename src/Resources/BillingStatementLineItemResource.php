<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class BillingStatementLineItemResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/billing_statement_line_items';
    }

    /**
     * Add a line item to a billing statement.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        string $billingStatementId,
        string $description,
        int $unitPrice,
        int $quantity,
        array $params = [],
    ): BillingStatementLineItem {
        return $this->requestResource(BillingStatementLineItem::class, 'POST', $this->resourceUri(), $this->mergeNamed($params, [
            'billing_statement_id' => $billingStatementId,
            'description' => $description,
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
        ]));
    }

    /**
     * Update a billing statement line item.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        string $id,
        ?string $description = null,
        ?int $unitPrice = null,
        ?int $quantity = null,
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
    public function delete(string $id): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($id));
    }
}
