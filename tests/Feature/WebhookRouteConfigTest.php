<?php

declare(strict_types=1);

use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Route;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexServiceProvider;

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

    // Clear all routes and re-boot only the package's route registration
    $this->app['router']->setRoutes(new RouteCollection);
    (new PayrexServiceProvider($this->app))->packageBooted();

    expect(Route::has('payrex.webhook'))->toBeFalse();
});

it('runs configured middleware before the signature check', function (array|string $middleware) {
    config(['payrex.webhook.middleware' => $middleware]);

    $this->app['router']->setRoutes(new RouteCollection);
    (new PayrexServiceProvider($this->app))->packageBooted();
    Route::getRoutes()->refreshNameLookups();

    $route = Route::getRoutes()->getByName('payrex.webhook');

    expect($route->middleware())->toBe(['throttle:120,1', VerifyWebhookSignature::class]);
})->with([
    'a list' => [['throttle:120,1']],
    'one name' => ['throttle:120,1'],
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

it('registers the route by default once a webhook secret is set', function (string|array $secret, ?string $enabled, bool $expected) {
    $variables = ['PAYREX_WEBHOOK_SECRET' => is_string($secret) ? $secret : null, 'PAYREX_WEBHOOK_ENABLED' => $enabled];
    $previous = [];

    foreach ($variables as $name => $value) {
        $previous[$name] = [$_ENV[$name] ?? null, $_SERVER[$name] ?? null];

        if ($value === null) {
            unset($_ENV[$name], $_SERVER[$name]);

            continue;
        }

        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    try {
        $config = require __DIR__.'/../../config/payrex.php';

        config([
            'payrex.webhook.enabled' => $config['webhook']['enabled'],
            'payrex.webhook.secret' => is_array($secret) ? $secret : $config['webhook']['secret'],
        ]);

        $this->app['router']->setRoutes(new RouteCollection);
        (new PayrexServiceProvider($this->app))->packageBooted();
        Route::getRoutes()->refreshNameLookups();

        expect(Route::has('payrex.webhook'))->toBe($expected);
    } finally {
        foreach ($previous as $name => [$env, $server]) {
            unset($_ENV[$name], $_SERVER[$name]);

            if ($env !== null) {
                $_ENV[$name] = $env;
            }

            if ($server !== null) {
                $_SERVER[$name] = $server;
            }
        }
    }
})->with([
    'no secret' => ['', null, false],
    'a secret' => ['whsk_1', null, true],
    'array secrets' => [['whsk_new', 'whsk_old'], null, true],
    'a secret, turned off' => ['whsk_1', 'false', false],
    'no secret, turned on' => ['', 'true', true],
]);
