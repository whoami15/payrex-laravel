<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class CustomerSessionResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/customer_sessions';
    }

    /**
     * Create a customer session that lets PayRex.js show and manage a customer's saved payment methods.
     *
     * @param  array{payment_element?: array{payment_method_save?: 'enabled'|'disabled', payment_method_remove?: 'enabled'|'disabled', payment_method_redisplay?: 'enabled'|'disabled'}}|null  $components
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        Customer|string $customerId,
        PaymentIntent|string|null $paymentIntentId = null,
        ?array $components = null,
        array $params = [],
    ): CustomerSession {
        return $this->requestResource(CustomerSession::class, 'POST', $this->resourceUri(), $this->mergeNamed($params, [
            'customer_id' => $this->resolveId($customerId),
            'payment_intent_id' => $this->resolveNullableId($paymentIntentId),
            'components' => $components,
        ]));
    }

    /**
     * Retrieve a customer session by ID.
     *
     * This endpoint is not in PayRex's API reference and may change.
     *
     * @throws PayrexException
     */
    public function retrieve(CustomerSession|string $id): CustomerSession
    {
        return $this->requestResource(CustomerSession::class, 'GET', $this->path($id));
    }
}
