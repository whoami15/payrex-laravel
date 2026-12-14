<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

it('delivers a signed webhook for an event type to the package route', function () {
    Event::fake([PaymentIntentSucceeded::class]);

    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded, ['amount' => 25000])->assertOk();

    Event::assertDispatched(PaymentIntentSucceeded::class, fn (PaymentIntentSucceeded $event) => $event->data()->amount === 25000);
});

it('delivers a whole payload', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    $payload = WebhookPayload::make('payment_intent.succeeded', ['id' => 'pi_given']);

    $this->postPayrexWebhook($payload)->assertOk();

    Event::assertDispatched(PaymentIntentSucceeded::class, fn (PaymentIntentSucceeded $event) => $event->data()->id === 'pi_given');
});

it('signs with a test secret the route accepts when none is configured', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    config(['payrex.webhook.secret' => '']);
    app()->forgetInstance(VerifyWebhookSignature::class);

    $this->postPayrexWebhook('payment_intent.succeeded')->assertOk();

    Event::assertDispatched(PaymentIntentSucceeded::class);
    expect(config('payrex.webhook.secret'))->toStartWith('whsk_');
});

it('signs with a test secret that constructEvent() accepts on a faked client', function () {
    config(['payrex.webhook.secret' => '']);
    app()->forgetInstance(VerifyWebhookSignature::class);
    Payrex::fake();

    Route::post('my-webhook', function (Request $request) {
        $event = Payrex::constructEvent($request->getContent(), (string) $request->header('Payrex-Signature'));
        Payrex::paymentIntents()->retrieve('pi_1');

        return $event->eventType()->value;
    });

    $this->postPayrexWebhook('payment_intent.succeeded', uri: 'my-webhook')
        ->assertOk()
        ->assertContent('payment_intent.succeeded');

    Payrex::assertSent('GET payment_intents/pi_1');
});

it('signs with the given secret', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    VerifyWebhookSignature::resolveSecretUsing(fn () => 'whsk_tenant');

    $this->postPayrexWebhook('payment_intent.succeeded')->assertForbidden();
    $this->postPayrexWebhook('payment_intent.succeeded', secret: 'whsk_tenant')->assertOk();
});

it('forgets a webhook secret resolver when Laravel tears the test down', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    VerifyWebhookSignature::resolveSecretUsing(fn (): ?string => null);

    $this->postPayrexWebhook('payment_intent.succeeded')->assertForbidden();

    $this->callBeforeApplicationDestroyedCallbacks();

    $this->postPayrexWebhook('payment_intent.succeeded')->assertOk();
});

it('posts to a route of your own', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    Route::post('tenants/webhook', WebhookController::class)->middleware(VerifyWebhookSignature::class);

    $this->postPayrexWebhook('payment_intent.succeeded', uri: 'tenants/webhook')->assertOk();

    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('registers the package webhook route on the fly when it was not loaded at boot', function () {
    Event::fake([PaymentIntentSucceeded::class]);
    $this->app['router']->setRoutes(new RouteCollection);

    $this->postPayrexWebhook('payment_intent.succeeded')->assertOk();

    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('refuses to post to the package webhook route when the app turned it off', function (bool|string $enabled) {
    config(['payrex.webhook.enabled' => $enabled]);
    $this->app['router']->setRoutes(new RouteCollection);

    $this->postPayrexWebhook('payment_intent.succeeded');
})->with([false, '0'])->throws(LogicException::class, 'payrex.webhook.enabled');

it('refuses data together with a whole payload', function () {
    $this->postPayrexWebhook(WebhookPayload::make('payment_intent.succeeded'), ['amount' => 1]);
})->throws(InvalidArgumentException::class);

it('supports comma-separated and array rotating webhook secrets in postPayrexWebhook()', function (string|array $secret) {
    config()->set('payrex.webhook.secret', $secret);
    app()->forgetScopedInstances();

    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)
        ->assertSuccessful()
        ->assertSee('Webhook handled');
})->with([
    'comma-separated rotating secrets' => ['whsk_primary, whsk_previous'],
    'array rotating secrets' => [['whsk_primary', 'whsk_previous']],
    'array rotating secrets with non-string entries' => [[null, 123, 'whsk_primary']],
]);

it('flushes PayrexClient macros on teardown and preserves Stringable webhook middleware', function () {
    PayrexClient::macro('tempMacro', fn (): string => 'ok');

    $this->tearDownInteractsWithPayrex();

    expect(PayrexClient::hasMacro('tempMacro'))->toBeFalse();

    config(['payrex.webhook.middleware' => [Str::of('throttle:120,1')]]);
    $this->app['router']->setRoutes(new RouteCollection);
    Event::fake();

    $this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();
    expect(Route::getRoutes()->getByName('payrex.webhook')?->middleware())
        ->toContain('throttle:120,1');
});
