<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Builders\CheckoutBuilder;
use LegionHQ\LaravelPayrex\Builders\PaymentIntentBuilder;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\RawResponse;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\PayrexClient;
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
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Transport\Transport;
use LogicException;
use SensitiveParameter;
use Throwable;

/**
 * @method static CheckoutBuilder checkout()
 * @method static PaymentIntentBuilder paymentIntent(int $amount)
 * @method static PaymentIntentResource paymentIntents()
 * @method static PaymentResource payments()
 * @method static RefundResource refunds()
 * @method static CustomerResource customers()
 * @method static CheckoutSessionResource checkoutSessions()
 * @method static WebhookResource webhooks()
 * @method static BillingStatementResource billingStatements()
 * @method static BillingStatementLineItemResource billingStatementLineItems()
 * @method static PayoutTransactionResource payoutTransactions()
 * @method static SetupIntentResource setupIntents()
 * @method static CustomerSessionResource customerSessions()
 * @method static string publicKey()
 * @method static bool isLiveMode()
 * @method static bool isTestMode()
 * @method static RawResponse request(string $method, string $uri, array<string, mixed> $params = [])
 * @method static void dispatchWebhook(PayrexEvent<PayrexObject>|array<array-key, mixed> $event)
 *
 * @see PayrexClient
 * @see PayrexFake
 */
class Payrex extends Facade
{
    /**
     * Verify a webhook signature and construct a typed event from the payload.
     *
     * When $secret or $tolerance is null, the configured webhook secret(s) or tolerance is used.
     * Defined here because Laravel's facade call would leave the secret in a stack trace.
     *
     * @param  string|array<int, string>|null  $secret
     * @return PayrexEvent<PayrexObject>
     *
     * @throws MissingWebhookSecretException
     * @throws WebhookVerificationException
     */
    public static function constructEvent(
        string $payload,
        string $signatureHeader,
        #[SensitiveParameter]
        string|array|null $secret = null,
        ?int $tolerance = null,
    ): PayrexEvent {
        return static::client()->constructEvent($payload, $signatureHeader, $secret, $tolerance);
    }

    /**
     * Create a copy of the client that sends its requests with another secret key, such as a tenant's own PayRex account.
     *
     * Defined here for the same reason as constructEvent().
     *
     * @throws InvalidArgumentException
     */
    public static function withSecretKey(#[SensitiveParameter] string $secretKey): PayrexClient
    {
        return static::client()->withSecretKey($secretKey);
    }

    public static function isFake(): bool
    {
        return static::getFacadeApplication()?->bound(PayrexFake::class) ?? false;
    }

    /**
     * Replace the PayRex transport with a fake that records requests and answers with sample payloads.
     *
     * @param  array<string, array<array-key, mixed>|(Closure(RecordedRequest): (array<array-key, mixed>|Throwable|null))|Throwable|null>  $responses
     */
    public static function fake(array $responses = []): PayrexFake
    {
        $app = static::getFacadeApplication();

        if ($app === null) {
            throw new LogicException('Payrex::fake() requires a booted Laravel application container.');
        }

        if ($app->bound(PayrexFake::class)) {
            $app->offsetUnset(PayrexFake::class);
            $app->forgetInstance(Transport::class);
            $app->forgetInstance(PayrexClient::class);
            static::clearResolvedInstance(PayrexClient::class);
        }

        $client = static::client();

        $fake = new PayrexFake(
            responses: $responses,
            liveMode: $client->isLiveMode(),
            testMode: $client->isTestMode(),
        );

        $app->instance(Transport::class, $fake);
        $app->instance(PayrexFake::class, $fake);

        static::swap($client->withTransport($fake));

        return $fake;
    }

    /**
     * Get the requests the fake recorded, or only the ones the callback accepts.
     *
     * @param  (Closure(RecordedRequest): bool)|null  $callback
     * @return list<RecordedRequest>
     */
    public static function recorded(?Closure $callback = null): array
    {
        return static::fakeTransport()->recorded($callback);
    }

    /**
     * Assert that a request was sent: one the callback accepts, or one matching a key such as "POST payment_intents", with the given parameters.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Parameters the request must have been sent with; see RecordedRequest::hasParams()
     */
    public static function assertSent(Closure|string $request, array $params = []): void
    {
        static::fakeTransport()->assertSent($request, $params);
    }

    /**
     * Assert that a request was sent: one the callback accepts, or one matching a key such as "POST refunds", with exactly the given parameters and no others.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Every parameter the request must have been sent with; see RecordedRequest::hasExactParams()
     */
    public static function assertSentExactly(Closure|string $request, array $params): void
    {
        static::fakeTransport()->assertSentExactly($request, $params);
    }

    /**
     * Assert that no request was sent that the callback accepts, or that matches a key such as "POST refunds" with the given parameters.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Parameters that make a request count; see RecordedRequest::hasParams()
     */
    public static function assertNotSent(Closure|string $request, array $params = []): void
    {
        static::fakeTransport()->assertNotSent($request, $params);
    }

    public static function assertNothingSent(): void
    {
        static::fakeTransport()->assertNothingSent();
    }

    public static function assertSentCount(int $count): void
    {
        static::fakeTransport()->assertSentCount($count);
    }

    /**
     * Assert that a matching request was sent exactly the given number of times.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params
     */
    public static function assertSentTimes(Closure|string $request, int $times, array $params = []): void
    {
        static::fakeTransport()->assertSentTimes($request, $times, $params);
    }

    /**
     * Assert that a request was sent using a specific secret key (via withSecretKey()).
     *
     * @param  (Closure(RecordedRequest): bool)|string|null  $request
     * @param  array<string, mixed>  $params
     */
    public static function assertSentWithSecretKey(#[SensitiveParameter] string $secretKey, Closure|string|null $request = null, array $params = []): void
    {
        static::fakeTransport()->assertSentWithSecretKey($secretKey, $request, $params);
    }

    protected static function client(): PayrexClient
    {
        $client = static::getFacadeRoot();

        if (! $client instanceof PayrexClient) {
            throw new LogicException('The Payrex facade must resolve to a PayrexClient.');
        }

        return $client;
    }

    protected static function fakeTransport(): PayrexFake
    {
        $app = static::getFacadeApplication();

        if (! $app?->bound(PayrexFake::class)) {
            throw new LogicException('Call Payrex::fake() before making assertions.');
        }

        return $app->make(PayrexFake::class);
    }

    protected static function getFacadeAccessor(): string
    {
        return PayrexClient::class;
    }

    /**
     * Refuse to mock or spy on the client: Mockery's own message about the final class does not say what to do instead.
     */
    protected static function getMockableClass(): never
    {
        throw new LogicException('The Payrex facade cannot be mocked because PayrexClient is final. Call Payrex::fake() to answer requests with sample data, then assert them with Payrex::assertSent().');
    }
}
