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
use LegionHQ\LaravelPayrex\Support\Amount;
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
 * @method static string defaultCurrency()
 * @method static string publicKey()
 * @method static bool isLiveMode()
 * @method static bool isTestMode()
 * @method static string formatAmount(int $centavos, ?string $currency = null)
 * @method static RawResponse request(string $method, string $uri, array<string, mixed> $params = [])
 * @method static PayrexClient withSecretKey(string $secretKey)
 * @method static PayrexEvent<PayrexObject> constructEvent(string $payload, string $signatureHeader, string|array<int, string>|null $secret = null, ?int $tolerance = null)
 * @method static void dispatchWebhook(PayrexEvent<PayrexObject>|array<array-key, mixed> $event)
 *
 * @see PayrexClient
 * @see PayrexFake
 */
class Payrex extends Facade
{
    /**
     * Convert an amount in major units (for example 999.50 PHP) to integer centavos.
     *
     * @throws InvalidArgumentException
     */
    public static function toCentavos(int|float|string $amount): int
    {
        return Amount::toCentavos($amount);
    }

    /**
     * Convert integer centavos to major currency units (for example 99950 -> 999.5).
     */
    public static function toMajor(int $centavos): float
    {
        return Amount::toMajor($centavos);
    }

    /**
     * Convert integer centavos to an exact plain decimal string (for example 99950 -> "999.50").
     */
    public static function toDecimal(int $centavos): string
    {
        return Amount::toDecimal($centavos);
    }

    /**
     * Register a custom currency formatter for Payrex::formatAmount() and all DTO formatted*() helpers.
     *
     * Pass null to restore the built-in exact integer formatter.
     *
     * @param  (Closure(int, string): string)|null  $formatter
     */
    public static function formatAmountUsing(?Closure $formatter): void
    {
        Amount::formatUsing($formatter);
    }

    /**
     * Determine whether the PayRex transport is currently faked via Payrex::fake().
     */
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

        $client = static::getFacadeRoot();

        if (! $client instanceof PayrexClient) {
            throw new LogicException('The Payrex facade must resolve to a PayrexClient.');
        }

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

    /**
     * Assert that no requests were sent.
     */
    public static function assertNothingSent(): void
    {
        static::fakeTransport()->assertNothingSent();
    }

    /**
     * Assert that the given number of requests were sent.
     */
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

    /**
     * Get the fake transport installed by fake().
     */
    protected static function fakeTransport(): PayrexFake
    {
        $app = static::getFacadeApplication();

        if ($app === null) {
            throw new LogicException('Call Payrex::fake() before making assertions.');
        }

        if (! $app->bound(PayrexFake::class)) {
            throw new LogicException('Call Payrex::fake() before making assertions.');
        }

        return $app->make(PayrexFake::class);
    }

    /**
     * Get the registered name of the component.
     */
    protected static function getFacadeAccessor(): string
    {
        return PayrexClient::class;
    }

    /**
     * Refuse to mock the client, pointing to Payrex::fake() instead.
     *
     * Mockery cannot mock the final PayrexClient, and its own message does
     * not say what to do. The fake answers every resource method with
     * sample data and records the requests for assertions.
     */
    public static function shouldReceive(): never
    {
        static::refuseMock();
    }

    /**
     * Refuse to mock the client, pointing to Payrex::fake() instead.
     */
    public static function expects(): never
    {
        static::refuseMock();
    }

    /**
     * Refuse to spy on the client, pointing to Payrex::fake() instead.
     */
    public static function spy(): never
    {
        static::refuseMock();
    }

    /**
     * Refuse to mock the client partially, pointing to Payrex::fake() instead.
     */
    public static function partialMock(): never
    {
        static::refuseMock();
    }

    /**
     * Throw the exception that explains how to fake PayRex in a test.
     */
    protected static function refuseMock(): never
    {
        throw new LogicException('The Payrex facade cannot be mocked because PayrexClient is final. Call Payrex::fake() to answer requests with sample data, then assert them with Payrex::assertSent().');
    }
}
