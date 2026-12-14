<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Illuminate\Support\Traits\Macroable;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Builders\CheckoutBuilder;
use LegionHQ\LaravelPayrex\Builders\PaymentIntentBuilder;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\RawResponse;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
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
use LegionHQ\LaravelPayrex\Support\Amount;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;
use SensitiveParameter;
use SensitiveParameterValue;

final class PayrexClient
{
    use Macroable;

    protected ?PaymentIntentResource $paymentIntents = null;

    protected ?PaymentResource $payments = null;

    protected ?RefundResource $refunds = null;

    protected ?CustomerResource $customers = null;

    protected ?CheckoutSessionResource $checkoutSessions = null;

    protected ?WebhookResource $webhooks = null;

    protected ?BillingStatementResource $billingStatements = null;

    protected ?BillingStatementLineItemResource $billingStatementLineItems = null;

    protected ?PayoutTransactionResource $payoutTransactions = null;

    protected ?SetupIntentResource $setupIntents = null;

    protected ?CustomerSessionResource $customerSessions = null;

    protected readonly SensitiveParameterValue $webhookSecret;

    /** @param  string|array<int, string>  $webhookSecret */
    public function __construct(
        protected readonly Transport $transport,
        protected readonly string $currency = 'PHP',
        #[SensitiveParameter]
        string|array $webhookSecret = '',
        protected readonly int $webhookTolerance = 300,
        protected readonly string $publicKey = '',
    ) {
        $this->webhookSecret = new SensitiveParameterValue($webhookSecret);
    }

    /**
     * Create a client that talks to the PayRex API over HTTP.
     *
     * @param  string|array<int, string>  $webhookSecret
     *
     * @throws InvalidArgumentException
     */
    public static function make(
        #[SensitiveParameter]
        string $secretKey,
        string $baseUrl = 'https://api.payrexhq.com',
        int $timeout = 30,
        int $connectTimeout = 30,
        int $retries = 0,
        int $retryDelay = 100,
        string $currency = 'PHP',
        #[SensitiveParameter]
        string|array $webhookSecret = '',
        int $webhookTolerance = 300,
        string $publicKey = '',
    ): self {
        if (trim($secretKey) === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        $transport = new HttpTransport($secretKey, $baseUrl, $timeout, $connectTimeout, $retries, $retryDelay);
        $resolvedCurrency = trim($currency) === '' ? 'PHP' : trim($currency);

        return new self($transport, $resolvedCurrency, $webhookSecret, $webhookTolerance, trim($publicKey));
    }

    /**
     * Create a copy of the client that sends its requests with another secret key, such as a tenant's own PayRex account.
     *
     * The copy keeps the base URL, timeouts, retries, default currency,
     * public key and webhook settings, and goes through Payrex::fake() in tests.
     *
     * @throws InvalidArgumentException
     */
    public function withSecretKey(#[SensitiveParameter] string $secretKey): self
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
        return new self($transport, $this->currency, $this->webhookSecret(), $this->webhookTolerance, $this->publicKey);
    }

    public function checkout(): CheckoutBuilder
    {
        return new CheckoutBuilder($this->checkoutSessions(), $this);
    }

    /**
     * Start a fluent payment intent builder for the given amount in centavos.
     *
     * @param  int  $amount  In centavos; a float is refused
     *
     * @throws InvalidArgumentException
     */
    public function paymentIntent(int|float $amount): PaymentIntentBuilder
    {
        return new PaymentIntentBuilder($this->paymentIntents(), Amount::centavos($amount), $this);
    }

    public function paymentIntents(): PaymentIntentResource
    {
        return $this->paymentIntents ??= new PaymentIntentResource($this->transport, $this->currency);
    }

    public function payments(): PaymentResource
    {
        return $this->payments ??= new PaymentResource($this->transport, $this->currency);
    }

    public function refunds(): RefundResource
    {
        return $this->refunds ??= new RefundResource($this->transport, $this->currency);
    }

    public function customers(): CustomerResource
    {
        return $this->customers ??= new CustomerResource($this->transport, $this->currency);
    }

    public function checkoutSessions(): CheckoutSessionResource
    {
        return $this->checkoutSessions ??= new CheckoutSessionResource($this->transport, $this->currency);
    }

    public function webhooks(): WebhookResource
    {
        return $this->webhooks ??= new WebhookResource($this->transport, $this->currency);
    }

    public function billingStatements(): BillingStatementResource
    {
        return $this->billingStatements ??= new BillingStatementResource($this->transport, $this->currency);
    }

    public function billingStatementLineItems(): BillingStatementLineItemResource
    {
        return $this->billingStatementLineItems ??= new BillingStatementLineItemResource($this->transport, $this->currency);
    }

    public function payoutTransactions(): PayoutTransactionResource
    {
        return $this->payoutTransactions ??= new PayoutTransactionResource($this->transport, $this->currency);
    }

    public function setupIntents(): SetupIntentResource
    {
        return $this->setupIntents ??= new SetupIntentResource($this->transport, $this->currency);
    }

    public function customerSessions(): CustomerSessionResource
    {
        return $this->customerSessions ??= new CustomerSessionResource($this->transport, $this->currency);
    }

    /**
     * Send a request to a PayRex endpoint this package has no method for yet.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws InvalidArgumentException
     * @throws PayrexException
     */
    public function request(string $method, string $uri, array $params = []): RawResponse
    {
        return RawResponse::from($this->transport->request($method, $uri, $params));
    }

    public function defaultCurrency(): string
    {
        return $this->currency;
    }

    /**
     * Get the configured PayRex publishable public key (for PayRex.js Elements).
     */
    public function publicKey(): string
    {
        return $this->publicKey;
    }

    public function isLiveMode(): bool
    {
        return $this->transport->isLiveMode();
    }

    public function isTestMode(): bool
    {
        return $this->transport->isTestMode();
    }

    /**
     * Verify a webhook signature and construct a typed event from the payload.
     *
     * When $secret or $tolerance is null, the configured webhook secret(s) or tolerance is used.
     *
     * @param  string|array<int, string>|null  $secret
     * @return PayrexEvent<PayrexObject>
     *
     * @throws MissingWebhookSecretException
     * @throws WebhookVerificationException
     */
    public function constructEvent(
        string $payload,
        string $signatureHeader,
        #[SensitiveParameter]
        string|array|null $secret = null,
        ?int $tolerance = null,
    ): PayrexEvent {
        WebhookSignature::verifyHeader($payload, $signatureHeader, $secret ?? $this->webhookSecret(), $tolerance ?? $this->webhookTolerance);

        $data = json_decode($payload, true);

        if (! PayrexEvent::isValidWebhookPayload($data)) {
            throw WebhookVerificationException::invalidPayload();
        }

        return PayrexEvent::constructFrom($data);
    }

    /**
     * Dispatch WebhookReceived, then the event class for the webhook's type, from a webhook controller of your own.
     *
     * An exception from a listener reaches the caller, so that PayRex sends the webhook again. This handles
     * repeated deliveries again, and dispatches neither WebhookProcessed nor WebhookFailed.
     *
     * @param  PayrexEvent<PayrexObject>|array<array-key, mixed>  $event
     */
    public function dispatchWebhook(PayrexEvent|array $event): void
    {
        PayrexEvent::dispatchWebhook($event instanceof PayrexEvent ? $event->payload : $event);
    }

    /** @return string|array<int, string> */
    protected function webhookSecret(): string|array
    {
        /** @var string|array<int, string> */
        return $this->webhookSecret->getValue();
    }
}
