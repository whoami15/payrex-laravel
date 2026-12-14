<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\RawResponse;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Resources\BillingStatementLineItemResource;
use LegionHQ\LaravelPayrex\Resources\BillingStatementResource;
use LegionHQ\LaravelPayrex\Resources\CheckoutSessionResource;
use LegionHQ\LaravelPayrex\Resources\CustomerResource;
use LegionHQ\LaravelPayrex\Resources\CustomerSessionResource;
use LegionHQ\LaravelPayrex\Resources\PaymentIntentResource;
use LegionHQ\LaravelPayrex\Resources\PaymentResource;
use LegionHQ\LaravelPayrex\Resources\PayoutTransactionResource;
use LegionHQ\LaravelPayrex\Resources\RefundResource;
use LegionHQ\LaravelPayrex\Resources\SetupIntentResource;
use LegionHQ\LaravelPayrex\Resources\WebhookResource;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;

final class PayrexClient
{
    protected readonly PaymentIntentResource $paymentIntents;

    protected readonly PaymentResource $payments;

    protected readonly RefundResource $refunds;

    protected readonly CustomerResource $customers;

    protected readonly CheckoutSessionResource $checkoutSessions;

    protected readonly WebhookResource $webhooks;

    protected readonly BillingStatementResource $billingStatements;

    protected readonly BillingStatementLineItemResource $billingStatementLineItems;

    protected readonly PayoutTransactionResource $payoutTransactions;

    protected readonly SetupIntentResource $setupIntents;

    protected readonly CustomerSessionResource $customerSessions;

    /**
     * Create a new PayRex client instance.
     */
    public function __construct(
        protected readonly Transport $transport,
        protected readonly string $currency = 'PHP',
        protected readonly string $webhookSecret = '',
        protected readonly int $webhookTolerance = 300,
    ) {
        $this->paymentIntents = new PaymentIntentResource($this->transport, $this->currency);
        $this->payments = new PaymentResource($this->transport, $this->currency);
        $this->refunds = new RefundResource($this->transport, $this->currency);
        $this->customers = new CustomerResource($this->transport, $this->currency);
        $this->checkoutSessions = new CheckoutSessionResource($this->transport, $this->currency);
        $this->webhooks = new WebhookResource($this->transport, $this->currency);
        $this->billingStatements = new BillingStatementResource($this->transport, $this->currency);
        $this->billingStatementLineItems = new BillingStatementLineItemResource($this->transport, $this->currency);
        $this->payoutTransactions = new PayoutTransactionResource($this->transport, $this->currency);
        $this->setupIntents = new SetupIntentResource($this->transport, $this->currency);
        $this->customerSessions = new CustomerSessionResource($this->transport, $this->currency);
    }

    /**
     * Create a client that talks to the PayRex API over HTTP.
     */
    public static function make(
        string $secretKey,
        string $baseUrl = 'https://api.payrexhq.com',
        int $timeout = 30,
        int $connectTimeout = 30,
        int $retries = 0,
        int $retryDelay = 100,
        string $currency = 'PHP',
        string $webhookSecret = '',
        int $webhookTolerance = 300,
    ): self {
        if ($secretKey === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        $transport = new HttpTransport($secretKey, $baseUrl, $timeout, $connectTimeout, $retries, $retryDelay);

        return new self($transport, $currency, $webhookSecret, $webhookTolerance);
    }

    /**
     * Create a copy of the client that sends its requests with another secret key, such as a tenant's own PayRex account.
     *
     * The copy keeps the base URL, timeouts, retries, default currency and
     * webhook settings, and goes through Payrex::fake() in tests.
     */
    public function withSecretKey(string $secretKey): self
    {
        return $this->withTransport($this->transport->withSecretKey($secretKey));
    }

    /**
     * Create a copy of the client that sends its requests through the given transport.
     *
     * @internal Used by Payrex::fake().
     */
    public function withTransport(Transport $transport): self
    {
        return new self($transport, $this->currency, $this->webhookSecret, $this->webhookTolerance);
    }

    /**
     * Get the payment intents resource.
     */
    public function paymentIntents(): PaymentIntentResource
    {
        return $this->paymentIntents;
    }

    /**
     * Get the payments resource.
     */
    public function payments(): PaymentResource
    {
        return $this->payments;
    }

    /**
     * Get the refunds resource.
     */
    public function refunds(): RefundResource
    {
        return $this->refunds;
    }

    /**
     * Get the customers resource.
     */
    public function customers(): CustomerResource
    {
        return $this->customers;
    }

    /**
     * Get the checkout sessions resource.
     */
    public function checkoutSessions(): CheckoutSessionResource
    {
        return $this->checkoutSessions;
    }

    /**
     * Get the webhooks resource.
     */
    public function webhooks(): WebhookResource
    {
        return $this->webhooks;
    }

    /**
     * Get the billing statements resource.
     */
    public function billingStatements(): BillingStatementResource
    {
        return $this->billingStatements;
    }

    /**
     * Get the billing statement line items resource.
     */
    public function billingStatementLineItems(): BillingStatementLineItemResource
    {
        return $this->billingStatementLineItems;
    }

    /**
     * Get the payout transactions resource.
     */
    public function payoutTransactions(): PayoutTransactionResource
    {
        return $this->payoutTransactions;
    }

    /**
     * Get the setup intents resource.
     */
    public function setupIntents(): SetupIntentResource
    {
        return $this->setupIntents;
    }

    /**
     * Get the customer sessions resource.
     */
    public function customerSessions(): CustomerSessionResource
    {
        return $this->customerSessions;
    }

    /**
     * Send a request to a PayRex endpoint this package has no method for yet.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws PayrexException
     */
    public function request(string $method, string $uri, array $params = []): RawResponse
    {
        return RawResponse::from($this->transport->request($method, $uri, $params));
    }

    /**
     * Get the default currency.
     */
    public function defaultCurrency(): string
    {
        return $this->currency;
    }

    /**
     * Verify a webhook signature and construct a typed event from the payload.
     *
     * When $secret or $tolerance is null, the configured webhook secret or tolerance is used.
     *
     * @return PayrexEvent<PayrexObject>
     *
     * @throws WebhookVerificationException
     */
    public function constructEvent(
        string $payload,
        string $signatureHeader,
        ?string $secret = null,
        ?int $tolerance = null,
    ): PayrexEvent {
        WebhookSignature::verifyHeader($payload, $signatureHeader, $secret ?? $this->webhookSecret, $tolerance ?? $this->webhookTolerance);

        $data = json_decode($payload, true);

        if (! is_array($data)) {
            throw WebhookVerificationException::invalidPayload();
        }

        return PayrexEvent::constructFrom($data);
    }
}
