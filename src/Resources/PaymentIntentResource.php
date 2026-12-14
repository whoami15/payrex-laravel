<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class PaymentIntentResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/payment_intents';
    }

    /**
     * Create a new payment intent.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<string>, allowed_funding?: array<string>}, bdo_installment?: array{installment_types?: array<InstallmentType|string>, payment_terms?: array<int>}}|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        int $amount,
        ?array $paymentMethods = null,
        ?string $currency = null,
        ?string $description = null,
        ?string $statementDescriptor = null,
        ?string $customerId = null,
        ?array $paymentMethodOptions = null,
        ?array $metadata = null,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'amount' => $amount,
            'payment_methods' => $paymentMethods,
            'currency' => $currency,
            'description' => $description,
            'statement_descriptor' => $statementDescriptor,
            'customer_id' => $customerId,
            'payment_method_options' => $paymentMethodOptions,
            'metadata' => $metadata,
        ])));
    }

    /**
     * Retrieve a payment intent by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(string $id): PaymentIntent
    {
        return $this->requestResource(PaymentIntent::class, 'GET', $this->path($id));
    }

    /**
     * Retrieve the payment intent a client secret belongs to, such as the one PayRex adds to your return URL.
     *
     * Throws InvalidClientSecretException when the value is not a client
     * secret, does not match the payment intent it names, or names one that
     * does not exist, so a guessed payment intent ID in a query string reveals
     * nothing.
     *
     * @throws PayrexException
     */
    public function retrieveByClientSecret(string $clientSecret): PaymentIntent
    {
        return $this->retrieveWithClientSecret(PaymentIntent::class, $clientSecret);
    }

    /**
     * Cancel a payment intent.
     *
     * @throws PayrexException
     */
    public function cancel(string $id): PaymentIntent
    {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'cancel'));
    }

    /**
     * Capture an authorized payment intent, up to its amountCapturable.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function capture(
        string $id,
        int $amount,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'capture'), $this->mergeNamed($params, [
            'amount' => $amount,
        ]));
    }

    /**
     * Update a payment intent.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        string $id,
        ?int $amount = null,
        ?string $description = null,
        ?string $customerId = null,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'amount' => $amount,
            'description' => $description,
            'customer_id' => $customerId,
        ]));
    }

    /**
     * Attach a saved payment method to a payment intent to charge it.
     *
     * The returned intent is usually still processing; listen for
     * PaymentIntentSucceeded for the final state.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function attach(
        string $id,
        string $paymentMethodId,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'attach'), $this->mergeNamed($params, [
            'payment_method_id' => $paymentMethodId,
        ]));
    }
}
