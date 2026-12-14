<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class RefundResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/refunds';
    }

    /**
     * Refund all or part of a payment.
     *
     * @param  array<string, string>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        string $paymentId,
        int $amount,
        RefundReason|string $reason,
        ?string $currency = null,
        ?string $description = null,
        ?string $remarks = null,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        return $this->requestResource(Refund::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'payment_id' => $paymentId,
            'amount' => $amount,
            'reason' => $reason,
            'currency' => $currency,
            'description' => $description,
            'remarks' => $remarks,
            'metadata' => $metadata,
        ])));
    }

    /**
     * Update a refund.
     *
     * @param  array<string, string>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        string $id,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        return $this->requestResource(Refund::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'metadata' => $metadata,
        ]));
    }
}
