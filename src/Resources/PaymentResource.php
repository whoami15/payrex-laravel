<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class PaymentResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/payments';
    }

    /**
     * Retrieve a payment by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(Payment|string $id): Payment
    {
        return $this->requestResource(Payment::class, 'GET', $this->path($id));
    }

    /**
     * Update a payment.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        Payment|string $id,
        ?string $description = null,
        ?array $metadata = null,
        array $params = [],
    ): Payment {
        return $this->requestResource(Payment::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'description' => $description,
            'metadata' => $metadata,
        ]));
    }
}
