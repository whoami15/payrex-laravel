<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Resources\PaymentIntentResource;

final class PaymentIntentBuilder extends PaymentBuilder
{
    /**
     * @param  int  $amount  In centavos
     */
    public function __construct(
        protected readonly PaymentIntentResource $paymentIntents,
        protected readonly int $amount,
        PayrexClient $client,
    ) {
        parent::__construct($client);
    }

    /**
     * @throws PayrexException
     */
    public function create(): PaymentIntent
    {
        return $this->paymentIntents->create($this->amount, customerId: $this->resolveCustomerId(), params: $this->params);
    }

    protected function parameters(): array
    {
        return [...$this->params, 'amount' => $this->amount];
    }
}
