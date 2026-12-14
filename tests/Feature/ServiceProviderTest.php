<?php

declare(strict_types=1);

use Carbon\CarbonInterval;
use Composer\InstalledVersions;
use Illuminate\Http\Client\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;

it('shares one client during a request', function () {
    $client = app(PayrexClient::class);

    expect($client)->toBeInstanceOf(PayrexClient::class);
    expect(app(PayrexClient::class))->toBe($client);
});

it('resolves the payrex alias', function () {
    expect(app('payrex'))->toBeInstanceOf(PayrexClient::class);
});

it('shares one HTTP transport during a request', function () {
    expect(app(Transport::class))->toBeInstanceOf(HttpTransport::class)
        ->and(app(Transport::class))->toBe(app(Transport::class));
});

it('reads the keys again for the next request of a long-running worker', function () {
    Http::fake(['*' => Http::response(loadFixture('customer/created.json'))]);
    Payrex::customers()->retrieve('cus_xxxxx');
    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();

    config(['payrex.secret_key' => 'sk_test_next', 'payrex.currency' => 'USD', 'payrex.webhook.secret' => 'whsk_next']);
    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();

    Payrex::customers()->retrieve('cus_xxxxx');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_next:')));
    expect(Payrex::defaultCurrency())->toBe('USD');
    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded, secret: 'whsk_next')->assertOk();
});

it('describes the configuration in php artisan about without showing a key', function () {
    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);

    expect(json_decode(Artisan::output(), true))->toBe(['payrex' => [
        'version' => InstalledVersions::getPrettyVersion('legionhq/laravel-payrex'),
        'secret_key' => 'TEST',
        'public_key' => 'TEST',
        'webhook_route' => 'POST /payrex/webhook',
        'webhook_secret' => 'SET',
    ]]);
});

it('says in php artisan about when a key or the webhook secret is not set, or a key is not one of PayRex', function () {
    config([
        'payrex.secret_key' => '',
        'payrex.public_key' => 'not_a_payrex_key',
        'payrex.webhook.secret' => '',
        'payrex.webhook.enabled' => null,
    ]);

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['payrex'])->toMatchArray([
        'secret_key' => 'NOT SET',
        'public_key' => 'UNRECOGNIZED',
        'webhook_route' => 'OFF',
        'webhook_secret' => 'NOT SET',
    ]);
});

it('falls back to safe defaults when api_base_url, currency, or webhook.path are empty', function () {
    config([
        'payrex.api_base_url' => '',
        'payrex.currency' => '',
        'payrex.webhook.path' => '',
    ]);

    app()->forgetScopedInstances();
    Payrex::clearResolvedInstance(PayrexClient::class);

    $client = app(PayrexClient::class);
    expect($client->defaultCurrency())->toBe('PHP');

    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/list.json'))]);
    $client->customers()->list();
    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customers');

    $this->app['router']->setRoutes(new RouteCollection);
    require __DIR__.'/../../routes/webhook.php';
    Route::getRoutes()->refreshNameLookups();
    expect(Route::getRoutes()->getByName('payrex.webhook')?->uri())->toBe('payrex/webhook');

    $this->app['router']->setRoutes(new RouteCollection);
    Event::fake();
    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();
    expect(Route::getRoutes()->getByName('payrex.webhook')?->uri())->toBe('payrex/webhook');
});

it('names a setting it cannot read', function (string $setting, mixed $value, string $class = PayrexClient::class) {
    config([$setting => $value]);
    app()->forgetScopedInstances();

    expect(fn () => app($class))->toThrow(InvalidArgumentException::class, "[{$setting}]");
})->with([
    'text' => ['payrex.timeout', 'soon'],
    'a decimal' => ['payrex.connect_timeout', 1.5],
    'infinity' => ['payrex.retries', INF],
    'a list' => ['payrex.webhook.tolerance', [300]],
    'a negative number' => ['payrex.retry_delay', -50],
    'neither true nor false' => ['payrex.webhook.deduplicate', 'maybe', WebhookController::class],
]);

it('knows whether it is faked', function () {
    expect(Payrex::isFake())->toBeFalse();

    Payrex::fake();
    expect(Payrex::isFake())->toBeTrue();
});

it('sends requests with the timeouts and retries from the config', function (array $config, int $timeout, int $connectTimeout, int $requests) {
    Sleep::fake();
    config($config);
    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();
    $sent = [];
    Http::fake(function ($request, array $options) use (&$sent) {
        $sent[] = [$options['timeout'], $options['connect_timeout']];

        return Http::response([], 500);
    });

    expect(fn () => Payrex::customers()->list())->toThrow(PayrexApiException::class)
        ->and($sent)->toBe(array_fill(0, $requests, [$timeout, $connectTimeout]));
})->with([
    'text from .env' => [['payrex.timeout' => ' 12 ', 'payrex.connect_timeout' => '7', 'payrex.retries' => '2'], 12, 7, 3],
    'numbers' => [['payrex.timeout' => 12, 'payrex.connect_timeout' => 7, 'payrex.retries' => 1], 12, 7, 2],
    'no time limit' => [['payrex.timeout' => '0', 'payrex.connect_timeout' => 0, 'payrex.retries' => 0], 0, 0, 1],
    'defaults for empty values' => [['payrex.timeout' => '', 'payrex.connect_timeout' => '', 'payrex.retries' => ''], 30, 30, 1],
]);

it('waits 100 milliseconds before a retry when the configured delay is empty', function () {
    Sleep::fake();
    config(['payrex.retries' => 1, 'payrex.retry_delay' => '']);
    app()->forgetScopedInstances();
    Payrex::clearResolvedInstances();
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn () => Payrex::customers()->list())->toThrow(PayrexApiException::class);

    Sleep::assertSlept(fn (CarbonInterval $duration): bool => $duration->totalMilliseconds == 100, 1);
});

it('turns the webhook route on when a secret is set, unless the config says otherwise', function (mixed $enabled, mixed $secret, bool $on) {
    config(['payrex.webhook.enabled' => $enabled, 'payrex.webhook.secret' => $secret]);

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['payrex']['webhook_route'])->toBe($on ? 'POST /payrex/webhook' : 'OFF');
})->with([
    'not configured, with a secret' => [null, 'whsk_1', true],
    'not configured, with a list of secrets' => [null, [null, 'whsk_1'], true],
    'not configured, without a secret' => [null, '', false],
    'blank, with a secret' => [' ', 'whsk_1', true],
    'off, with a secret' => ['false', 'whsk_1', false],
    'on, without a secret' => ['true', '', true],
]);
