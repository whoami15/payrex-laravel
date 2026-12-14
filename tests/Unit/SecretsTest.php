<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;

it('keeps secrets out of everything an object can be turned into', function (object $holder, Closure $export) {
    expect($export($holder))->not->toContain('leaked');
})->with([
    'the client' => fn () => PayrexClient::make(secretKey: 'sk_live_leaked', webhookSecret: 'whsk_leaked'),
    'a client for a tenant' => fn () => PayrexClient::make(secretKey: 'sk_live_1', webhookSecret: ['whsk_leaked', 'whsk_old_leaked'])->withSecretKey('sk_live_leaked'),
    'a resource' => fn () => PayrexClient::make(secretKey: 'sk_live_leaked')->customers(),
    'a builder' => fn () => PayrexClient::make(secretKey: 'sk_live_leaked')->checkout(),
    'the transport' => fn () => new HttpTransport('sk_live_leaked'),
    'the webhook middleware' => fn () => new VerifyWebhookSignature(['whsk_leaked', 'whsk_old_leaked']),
    'a webhook endpoint' => fn () => WebhookEndpoint::from(['id' => 'wh_1', 'secret_key' => 'whsk_leaked']),
    'a list of webhook endpoints' => fn () => new PayrexCollection(['data' => [['id' => 'wh_1', 'secret_key' => 'whsk_leaked']]], WebhookEndpoint::class),
    'the fake of a tenant' => fn () => (new PayrexFake)->withSecretKey('sk_test_leaked'),
    'a recorded request of a tenant' => fn () => new RecordedRequest('GET', 'customers', [], 'sk_test_leaked'),
])->with([
    'dump()' => fn (object $holder): string => dumpToText($holder),
    'var_dump()' => function (object $holder): string {
        ob_start();
        var_dump($holder);

        return (string) ob_get_clean();
    },
    'print_r()' => fn (object $holder): string => print_r($holder, true),
    'var_export()' => fn (object $holder): string => var_export($holder, true),
    'an array cast' => fn (object $holder): string => print_r((array) $holder, true),
    'json_encode()' => fn (object $holder): string => json_encode($holder, JSON_THROW_ON_ERROR),
    'serialize(), which writes a queued job to the database' => fn (object $holder): string => rescue(
        fn (): string => serialize($holder),
        fn (Throwable $exception): string => $exception->getMessage(),
        report: false,
    ),
]);

it('keeps the secret key out of a dumped connection error', function () {
    Http::fake(['*' => Http::failedConnection()]);

    expect(fn () => PayrexClient::make(secretKey: 'sk_live_leaked')->customers()->retrieve('cus_1'))
        ->toThrow(function (ApiConnectionException $exception) {
            expect(dumpToText($exception))->toContain('No response from PayRex')
                ->not->toContain('sk_live_leaked')
                ->not->toContain(base64_encode('sk_live_leaked:'));
        });
});

it('refuses to queue a resource under the fake, as it does with the real client', function () {
    Payrex::fake();

    expect(fn () => serialize(Payrex::refunds()))->toThrow(Exception::class, "Serialization of 'SensitiveParameterValue' is not allowed");
});

it('hides every parameter that takes a secret from stack traces', function () {
    $exposed = collect(packageClasses())
        ->flatMap(fn (string $class): array => (new ReflectionClass($class))->getMethods())
        ->flatMap(fn (ReflectionMethod $method): array => $method->getParameters())
        ->filter(fn (ReflectionParameter $parameter): bool => in_array($parameter->getName(), ['secret', 'secrets', 'secretKey', 'webhookSecret'], true))
        ->reject(fn (ReflectionParameter $parameter): bool => $parameter->getAttributes(SensitiveParameter::class) !== [])
        ->map(fn (ReflectionParameter $parameter): string => "{$parameter->getDeclaringClass()?->getName()}::{$parameter->getDeclaringFunction()->getName()}(\${$parameter->getName()})")
        ->unique()
        ->values()
        ->all();

    expect($exposed)->toBe([]);
});
