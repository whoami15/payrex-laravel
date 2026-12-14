<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Facades;

use Closure;
use Illuminate\Support\Facades\Facade;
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
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Transport\Transport;
use LogicException;
use Throwable;

/**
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
 * @method static RawResponse request(string $method, string $uri, array<string, mixed> $params = [])
 * @method static PayrexClient withSecretKey(string $secretKey)
 * @method static PayrexEvent<PayrexObject> constructEvent(string $payload, string $signatureHeader, ?string $secret = null, ?int $tolerance = null)
 *
 * @see PayrexClient
 * @see PayrexFake
 */
class Payrex extends Facade
{
    /**
     * Replace the PayRex transport with a fake that records requests and answers with sample payloads.
     *
     * @param  array<string, array<array-key, mixed>|(Closure(RecordedRequest): (array<array-key, mixed>|Throwable|null))|Throwable|null>  $responses
     */
    public static function fake(array $responses = []): PayrexFake
    {
        $fake = new PayrexFake($responses);
        $app = static::getFacadeApplication();

        $app?->instance(Transport::class, $fake);
        $app?->instance(PayrexFake::class, $fake);
        $client = static::getFacadeRoot();

        if (! $client instanceof PayrexClient) {
            throw new LogicException('The Payrex facade must resolve to a PayrexClient.');
        }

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
