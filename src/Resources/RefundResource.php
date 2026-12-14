<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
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
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        Payment|string $paymentId,
        int $amount,
        RefundReason|string $reason,
        ?string $currency = null,
        ?string $description = null,
        ?string $remarks = null,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        return $this->requestResource(Refund::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'payment_id' => $this->resolveId($paymentId),
            'amount' => $amount,
            'reason' => $reason,
            'currency' => $currency,
            'description' => $description,
            'remarks' => $remarks,
            'metadata' => $metadata,
        ])));
    }

    /**
     * Refund the entire remaining refundable balance of a payment.
     *
     * Accepts a Payment DTO or a payment ID string (which is retrieved first).
     * Defaults the refund reason to RefundReason::RequestedByCustomer when omitted.
     * Throws InvalidStateException when the payment has no remaining refundable balance.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function full(
        Payment|string $payment,
        RefundReason|string|null $reason = null,
        ?string $description = null,
        ?string $remarks = null,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        $resolvedPayment = $payment instanceof Payment
            ? $payment
            : (new PaymentResource($this->transport, $this->defaultCurrency))->retrieve($payment);

        $refundableAmount = $resolvedPayment->refundableAmount();

        if ($refundableAmount <= 0) {
            $reasonMessage = ! $resolvedPayment->isPaid()
                ? sprintf(
                    'payment status is "%s" and cannot be refunded.',
                    $resolvedPayment->status instanceof PaymentStatus ? $resolvedPayment->status->value : 'unknown',
                )
                : 'payment has no refundable balance.';

            throw InvalidStateException::forUnrefundablePayment(
                $resolvedPayment->id,
                $reasonMessage,
                $resolvedPayment->toArray(),
            );
        }

        return $this->create(
            paymentId: $resolvedPayment->id,
            amount: $refundableAmount,
            reason: $reason ?? RefundReason::RequestedByCustomer,
            currency: $resolvedPayment->currency,
            description: $description,
            remarks: $remarks,
            metadata: $metadata,
            params: $params,
        );
    }

    /**
     * Update a refund.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        Refund|string $id,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        return $this->requestResource(Refund::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'metadata' => $metadata,
        ]));
    }
}
