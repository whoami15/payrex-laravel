<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

final class PaymentIntentBuilder extends PaymentBuilder
{
    /**
     * @param  int  $amount  In centavos
     */
    public function __construct(
        PayrexClient $client,
        protected readonly int $amount,
    ) {
        parent::__construct($client);
    }

    /**
     * @throws PayrexException
     */
    public function create(): PaymentIntent
    {
        return $this->client->paymentIntents()->create($this->amount, customerId: $this->resolveCustomerId(), params: $this->params);
    }

    protected function parameters(): array
    {
        return [...$this->params, 'amount' => $this->amount];
    }
}
