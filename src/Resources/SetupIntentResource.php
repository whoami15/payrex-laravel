<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use SensitiveParameter;

final class SetupIntentResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/setup_intents';
    }

    /**
     * Create a setup intent to save a customer's payment method for later.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        Customer|string $customerId,
        ?array $paymentMethods = null,
        SetupIntentUsage|string|null $usage = null,
        ?string $description = null,
        ?array $metadata = null,
        array $params = [],
    ): SetupIntent {
        return $this->requestResource(SetupIntent::class, 'POST', $this->resourceUri(), $this->mergeNamed($params, [
            'customer_id' => $this->resolveId($customerId),
            'payment_methods' => $paymentMethods,
            'usage' => $usage,
            'description' => $description,
            'metadata' => $metadata,
        ]));
    }

    /**
     * Retrieve a setup intent by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(SetupIntent|string $id): SetupIntent
    {
        return $this->requestResource(SetupIntent::class, 'GET', $this->path($id));
    }

    /**
     * Retrieve the setup intent a client secret belongs to, such as the one PayRex adds to your return URL.
     *
     * Throws InvalidClientSecretException when the value is not a client
     * secret, does not match the setup intent it names, or names one that
     * does not exist, so a guessed setup intent ID in a query string reveals
     * nothing.
     *
     * @throws PayrexException
     */
    public function retrieveByClientSecret(#[SensitiveParameter] string $clientSecret): SetupIntent
    {
        return $this->retrieveWithClientSecret(SetupIntent::class, $clientSecret, 'si_');
    }

    /**
     * Cancel a setup intent.
     *
     * @throws PayrexException
     */
    public function cancel(SetupIntent|string $id): SetupIntent
    {
        return $this->requestResource(SetupIntent::class, 'POST', $this->path($id, 'cancel'));
    }
}
