<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexServiceProvider;

function registerPackageRoutes(): void
{
    Route::setRoutes(new RouteCollection);
    (new PayrexServiceProvider(app()))->packageBooted();
    Route::getRoutes()->refreshNameLookups();
}

it('registers webhook route when enabled', function () {
    expect(Route::has('payrex.webhook'))->toBeTrue();
});

it('uses the default webhook path', function () {
    $route = Route::getRoutes()->getByName('payrex.webhook');

    expect($route)->not->toBeNull()
        ->and($route->uri())->toBe('payrex/webhook');
});

it('does not register webhook route when disabled', function () {
    config(['payrex.webhook.enabled' => false]);
    registerPackageRoutes();

    expect(Route::has('payrex.webhook'))->toBeFalse();
});

it('runs configured middleware before the signature check', function (array|string $middleware) {
    config(['payrex.webhook.middleware' => $middleware]);
    registerPackageRoutes();

    $route = Route::getRoutes()->getByName('payrex.webhook');

    expect($route->middleware())->toBe(['throttle:120,1', VerifyWebhookSignature::class]);
})->with([
    'a list' => [['throttle:120,1']],
    'one name' => ['throttle:120,1'],
    'a Stringable' => [[Str::of('throttle:120,1')]],
]);

it('refuses a middleware Laravel cannot use instead of leaving it out', function () {
    config(['payrex.webhook.middleware' => [fn ($request, $next) => $next($request)]]);

    (new PayrexServiceProvider($this->app))->packageBooted();
})->throws(Error::class, 'Closure could not be converted to string');

it('only applies the signature check by default', function () {
    $route = Route::getRoutes()->getByName('payrex.webhook');

    expect($route->middleware())->toBe([VerifyWebhookSignature::class]);
});

it('reports a missing webhook secret instead of answering 403', function () {
    Exceptions::fake();
    config(['payrex.webhook.secret' => '']);
    app()->forgetInstance(VerifyWebhookSignature::class);

    $payload = json_encode(['id' => 'evt_123', 'type' => 'payment_intent.succeeded', 'data' => ['id' => 'pi_123', 'resource' => 'payment_intent']]);

    $this->call('POST', route('payrex.webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_any'),
    ], $payload)->assertStatus(500);

    Exceptions::assertReported(MissingWebhookSecretException::class);
});

it('registers the route unless PAYREX_WEBHOOK_ENABLED turns it off', function (?string $enabled, bool $expected) {
    $previous = [$_ENV['PAYREX_WEBHOOK_ENABLED'] ?? null, $_SERVER['PAYREX_WEBHOOK_ENABLED'] ?? null];
    unset($_ENV['PAYREX_WEBHOOK_ENABLED'], $_SERVER['PAYREX_WEBHOOK_ENABLED']);

    if ($enabled !== null) {
        $_ENV['PAYREX_WEBHOOK_ENABLED'] = $_SERVER['PAYREX_WEBHOOK_ENABLED'] = $enabled;
    }

    try {
        config(['payrex' => require __DIR__.'/../../config/payrex.php']);
    } finally {
        [$_ENV['PAYREX_WEBHOOK_ENABLED'], $_SERVER['PAYREX_WEBHOOK_ENABLED']] = $previous;
    }

    registerPackageRoutes();

    expect(Route::has('payrex.webhook'))->toBe($expected);
})->with([
    'not set' => [null, true],
    'empty' => ['', true],
    'true' => ['true', true],
    'false' => ['false', false],
]);

it('handles webhooks with a route cache that was built without a webhook secret', function () {
    config(['payrex.webhook.enabled' => null, 'payrex.webhook.secret' => '']);
    registerPackageRoutes();
    Route::setCompiledRoutes(Route::getRoutes()->compile());

    config(['payrex.webhook.secret' => 'whsk_production']);
    app()->forgetScopedInstances();

    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();
});
