<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Resources\PaymentIntentResource;

final class PaymentIntentBuilder extends PaymentBuilder
{
    /**
     * Create a new fluent payment intent builder (amount is in centavos).
     */
    public function __construct(
        protected readonly PaymentIntentResource $paymentIntents,
        protected readonly int $amount,
        PayrexClient $client,
    ) {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Payment intent amount must be greater than 0; {$amount} given.");
        }

        parent::__construct($client);
    }

    /**
     * Get the current builder state as a PayRex payload array without sending any API requests.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return array_replace(
            $this->params,
            array_filter([
                'amount' => $this->amount,
                'payment_methods' => $this->paymentMethods,
                'currency' => $this->currency,
                'description' => $this->description,
                'statement_descriptor' => $this->statementDescriptor,
                'customer_id' => $this->customerIdForArray(),
                'payment_method_options' => $this->resolvedPaymentMethodOptions(),
                'metadata' => $this->resolvedMetadata(),
            ], fn (mixed $value): bool => $value !== null),
        );
    }

    /**
     * Create the payment intent in PayRex.
     *
     * @throws PayrexException
     */
    public function create(): PaymentIntent
    {
        return $this->paymentIntents->create(
            amount: $this->amount,
            paymentMethods: $this->paymentMethods,
            currency: $this->currency,
            description: $this->description,
            statementDescriptor: $this->statementDescriptor,
            customerId: $this->resolveCustomerId(),
            paymentMethodOptions: $this->resolvedPaymentMethodOptions(),
            metadata: $this->resolvedMetadata(),
            params: $this->params,
        );
    }
}
