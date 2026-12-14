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
    protected function resourceUri(): string
    {
        return '/refunds';
    }

    /**
     * Refund all or part of a payment.
     *
     * @param  int  $amount  In centavos; a float is refused
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        Payment|string $paymentId,
        int|float $amount,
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
     * Throws InvalidStateException when the payment has no remaining refundable balance.
     *
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function full(
        Payment|string $paymentId,
        RefundReason|string $reason,
        ?string $description = null,
        ?string $remarks = null,
        ?array $metadata = null,
        array $params = [],
    ): Refund {
        $payment = $paymentId instanceof Payment
            ? $paymentId
            : (new PaymentResource($this->transport, $this->defaultCurrency))->retrieve($paymentId);

        $refundableAmount = $payment->refundableAmount();

        if ($refundableAmount <= 0) {
            $reasonMessage = ! $payment->isPaid()
                ? sprintf(
                    'payment status is "%s" and cannot be refunded.',
                    $payment->status instanceof PaymentStatus ? $payment->status->value : 'unknown',
                )
                : 'payment has no refundable balance.';

            throw InvalidStateException::forUnrefundablePayment(
                $payment->id,
                $reasonMessage,
                $payment->toArray(),
            );
        }

        return $this->create(
            paymentId: $payment->id,
            amount: $refundableAmount,
            reason: $reason,
            currency: $payment->currency,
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
