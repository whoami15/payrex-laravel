<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use SensitiveParameter;

/**
 * @phpstan-import-type PaymentMethodOptionsInput from PaymentMethodOptions
 */
final class PaymentIntentResource extends ApiResource
{
    protected function resourceUri(): string
    {
        return '/payment_intents';
    }

    /**
     * Create a new payment intent.
     *
     * @param  int  $amount  In centavos; a float is refused
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  PaymentMethodOptions|PaymentMethodOptionsInput|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        int|float $amount,
        ?array $paymentMethods = null,
        ?string $currency = null,
        ?string $description = null,
        ?string $statementDescriptor = null,
        Customer|string|null $customerId = null,
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
        ?array $metadata = null,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
            'amount' => $amount,
            'payment_methods' => $paymentMethods,
            'currency' => $currency,
            'description' => $description,
            'statement_descriptor' => $statementDescriptor,
            'customer_id' => $this->resolveNullableId($customerId),
            'payment_method_options' => $paymentMethodOptions,
            'metadata' => $metadata,
        ])));
    }

    /**
     * Retrieve a payment intent by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(PaymentIntent|string $id): PaymentIntent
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
    public function retrieveByClientSecret(#[SensitiveParameter] string $clientSecret): PaymentIntent
    {
        return $this->retrieveWithClientSecret(PaymentIntent::class, $clientSecret, 'pi_');
    }

    /**
     * Cancel a payment intent.
     *
     * @throws PayrexException
     */
    public function cancel(PaymentIntent|string $id): PaymentIntent
    {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'cancel'));
    }

    /**
     * Capture an authorized payment intent, up to its amountCapturable.
     *
     * When $amount is omitted (null), the intent is retrieved and its full
     * capturable amount is captured.
     *
     * @param  int|null  $amount  In centavos; a float is refused
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function capture(
        PaymentIntent|string $id,
        int|float|null $amount = null,
        array $params = [],
    ): PaymentIntent {
        $resolvedId = $this->resolveId($id);

        if ($amount !== null && $amount <= 0) {
            throw new InvalidArgumentException("Capture amount must be greater than 0; {$amount} given.");
        }

        if ($amount === null && array_key_exists('amount', $params) && $params['amount'] !== null) {
            if (! is_int($params['amount']) || $params['amount'] <= 0) {
                throw new InvalidArgumentException('Capture amount must be an integer greater than 0.');
            }
        }

        if ($amount === null && ! isset($params['amount'])) {
            $intent = $this->retrieve($resolvedId);
            $amount = $intent->amountCapturable;

            if ($amount === null || $amount <= 0) {
                throw InvalidStateException::forUncapturableIntent($resolvedId, $intent->toArray());
            }
        }

        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($resolvedId, 'capture'), $this->mergeNamed($params, [
            'amount' => $amount,
        ]));
    }

    /**
     * Update a payment intent.
     *
     * @param  int|null  $amount  In centavos; a float is refused
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        PaymentIntent|string $id,
        int|float|null $amount = null,
        ?string $description = null,
        Customer|string|null $customerId = null,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'amount' => $amount,
            'description' => $description,
            'customer_id' => $this->resolveNullableId($customerId),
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
        PaymentIntent|string $id,
        PaymentMethod|string $paymentMethodId,
        array $params = [],
    ): PaymentIntent {
        return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'attach'), $this->mergeNamed($params, [
            'payment_method_id' => $this->resolveId($paymentMethodId),
        ]));
    }
}
