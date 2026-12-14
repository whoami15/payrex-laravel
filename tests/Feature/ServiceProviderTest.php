<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Support\PayrexScripts;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;

it('registers the payrex client as a singleton', function () {
    $client = app(PayrexClient::class);

    expect($client)->toBeInstanceOf(PayrexClient::class);
    expect(app(PayrexClient::class))->toBe($client);
});

it('resolves the payrex alias', function () {
    expect(app('payrex'))->toBeInstanceOf(PayrexClient::class);
});

it('binds the HTTP transport as a singleton', function () {
    expect(app(Transport::class))->toBeInstanceOf(HttpTransport::class)
        ->and(app(Transport::class))->toBe(app(Transport::class));
});

it('describes the configuration in php artisan about without showing a key', function () {
    config()->set('payrex.retries', '2');

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);
    $output = Artisan::output();

    expect(json_decode($output, true))->toBe(['payrex' => [
        'version' => InstalledVersions::getPrettyVersion('legionhq/laravel-payrex'),
        'secret_key' => 'test',
        'public_key' => 'test',
        'currency' => 'PHP',
        'webhook_route' => true,
        'webhook_secret' => true,
        'webhook_deduplication' => true,
        'webhook_processing' => 'sync',
        'get_retries' => 2,
    ]])
        ->and($output)->not->toContain('sk_test_12345')
        ->and($output)->not->toContain('pk_test_12345')
        ->and($output)->not->toContain('whsk_test_secret');
});

it('shows the webhook route, the deduplication cache and a missing webhook secret in php artisan about', function () {
    config()->set('payrex.webhook.secret', '');
    config()->set('cache.default', 'array');

    $this->artisan('about', ['--only' => 'payrex'])
        ->expectsOutputToContain('POST /payrex/webhook')
        ->expectsOutputToContain('ON (array cache)')
        ->expectsOutputToContain('NOT SET')
        ->assertSuccessful();
});

it('flags a public key for another mode than the secret key in php artisan about', function () {
    config()->set('payrex.secret_key', 'sk_live_12345');

    $this->artisan('about', ['--only' => 'payrex'])
        ->expectsOutputToContain('test, but the secret key is live')
        ->assertSuccessful();
});

it('says when a key is not set or has a prefix PayRex does not use in php artisan about', function () {
    config()->set('payrex.secret_key', '');
    config()->set('payrex.public_key', 'not_a_payrex_key');
    config()->set('payrex.webhook.enabled', false);
    config()->set('payrex.webhook.deduplicate', false);

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['payrex'])
        ->toMatchArray([
            'secret_key' => 'not set',
            'public_key' => 'unrecognized',
            'webhook_route' => false,
            'webhook_deduplication' => false,
        ]);
});

it('falls back to safe defaults when api_base_url, currency, or webhook.path are blank strings', function () {
    config([
        'payrex.api_base_url' => '',
        'payrex.currency' => '   ',
        'payrex.webhook.path' => '   ',
        'payrex.retries' => -5,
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

    $this->artisan('about', ['--only' => 'payrex', '--json' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('"currency":"PHP"')
        ->expectsOutputToContain('"get_retries":0');
});

it('renders CSP-safe @payrexScripts Blade tags and ignores non-string attribute keys or src overrides', function () {
    expect(trim(Blade::render('@payrexScripts')))
        ->toBe('<script src="https://js.payrexhq.com"></script>')
        ->and(trim(Blade::render("@payrexScripts(['nonce' => \$nonce, 'defer' => true, 'src' => 'https://evil.test/x.js'])", ['nonce' => 'abc"123'])))
        ->toBe('<script src="https://js.payrexhq.com" nonce="abc&quot;123" defer></script>')
        ->and(PayrexScripts::render(['defer', 'nonce' => 'abc123']))
        ->toBe('<script src="https://js.payrexhq.com" nonce="abc123"></script>')
        ->and(PayrexScripts::render(['nonce' => ['array-ignored'], 'data-ok' => str('yes')]))
        ->toBe('<script src="https://js.payrexhq.com" data-ok="yes"></script>')
        ->and(Blade::render("@payrexScripts(['defer', 'nonce' => 'xyz'])"))
        ->toBe('<script src="https://js.payrexhq.com" nonce="xyz"></script>');
});

it('handles blank PAYREX_WEBHOOK_DEDUPLICATE, invalid config ints, empty middleware string, abstract jobs, and Payrex::isFake()', function () {
    config([
        'payrex.webhook.deduplicate' => '',
        'payrex.webhook.middleware' => '',
        'payrex.timeout' => '30.9',
        'payrex.retries' => INF,
    ]);

    $this->app['router']->setRoutes(new RouteCollection);
    require __DIR__.'/../../routes/webhook.php';
    Route::getRoutes()->refreshNameLookups();

    $route = Route::getRoutes()->getByName('payrex.webhook');
    expect($route?->middleware())->toBe([VerifyWebhookSignature::class]);

    $this->artisan('about', ['--only' => 'payrex', '--json' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('"webhook_deduplication":true')
        ->expectsOutputToContain('"get_retries":0');

    expect(Payrex::isFake())->toBeFalse()
        ->and(Payrex::toMajor(15050))->toBe(150.5)
        ->and(Payrex::toDecimal(15050))->toBe('150.50');

    Payrex::fake();
    expect(Payrex::isFake())->toBeTrue();

    // Abstract ProcessWebhook subclass is rejected as payrex.webhook.job
    $abstractJobClass = new class([]) extends ProcessWebhook {};
    expect($abstractJobClass)->toBeInstanceOf(ProcessWebhook::class);

    config(['payrex.webhook.job' => PayrexEvent::class]);
    app()->forgetInstance(WebhookController::class);

    expect(fn () => app(WebhookController::class))
        ->toThrow(InvalidArgumentException::class, 'instantiable');
});
