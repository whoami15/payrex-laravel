<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Routing\Router;
use Illuminate\Testing\TestResponse;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\PayrexServiceProvider;
use LegionHQ\LaravelPayrex\Support\Amount;
use LegionHQ\LaravelPayrex\WebhookSignature;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Test helpers for a Laravel test case: deliver signed PayRex webhooks to the app.
 */
trait InteractsWithPayrex
{
    /**
     * Forget a webhook secret resolver the test set, so the next test starts with the configured secret.
     *
     * Laravel calls this after each test of a test case that uses the trait.
     * The resolver is static and would otherwise outlive the application.
     */
    protected function tearDownInteractsWithPayrex(): void
    {
        VerifyWebhookSignature::clearSecretResolver();
        Amount::formatUsing(null);
        PayrexClient::flushMacros();
    }

    /**
     * Post a signed webhook to the app, the way PayRex delivers one.
     *
     * Give an event type to send a sample payload, with $data merged over
     * its data object, or give a whole payload, such as one built with
     * WebhookPayload::make(). Without a webhook secret configured, the
     * delivery is signed with a test secret that the route and
     * Payrex::constructEvent() are set to accept.
     *
     * @param  WebhookEventType|string|array<array-key, mixed>  $event
     * @param  array<string, mixed>  $data
     * @param  string|null  $secret  The secret to sign with, such as a tenant's; the configured secret by default
     * @param  string|null  $uri  The URI to post to; the package's webhook route by default
     * @return TestResponse<Response>
     */
    public function postPayrexWebhook(
        WebhookEventType|string|array $event,
        array $data = [],
        #[SensitiveParameter]
        ?string $secret = null,
        ?string $uri = null,
    ): TestResponse {
        if (is_array($event)) {
            if ($data !== []) {
                throw new InvalidArgumentException('Pass $data together with an event type only; put it in the payload when you give a whole payload.');
            }
        }

        $payload = json_encode(is_array($event) ? $event : WebhookPayload::make($event, $data), JSON_THROW_ON_ERROR);

        return $this->call('POST', $uri ?? $this->payrexWebhookUri(), server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PAYREX_SIGNATURE' => WebhookPayload::signature($payload, $secret ?? $this->payrexWebhookSecret()),
        ], content: $payload);
    }

    /**
     * Get the URI of the package's webhook route, registering it on the fly in tests when not yet loaded.
     */
    protected function payrexWebhookUri(): string
    {
        $router = app(Router::class);

        if (! $router->has('payrex.webhook')) {
            $config = app(Repository::class);
            $resolvedPath = PayrexServiceProvider::normalizeWebhookPath($config->get('payrex.webhook.path', 'payrex/webhook'));
            $configuredMiddleware = PayrexServiceProvider::normalizeWebhookMiddleware($config->get('payrex.webhook.middleware', []));

            $router->post($resolvedPath, WebhookController::class)
                ->middleware([...$configuredMiddleware, VerifyWebhookSignature::class])
                ->name('payrex.webhook');

            $router->getRoutes()->refreshNameLookups();
        }

        return app(UrlGenerator::class)->route('payrex.webhook');
    }

    /**
     * Get the configured webhook secret, configuring a test secret when there is none.
     *
     * The middleware and the client read the secret when they are built, so
     * both are rebuilt; the client keeps the faked transport, which stays bound.
     */
    protected function payrexWebhookSecret(): string
    {
        $config = app(Repository::class);
        $rawSecret = $config->get('payrex.webhook.secret');

        if (is_string($rawSecret)) {
            $secrets = WebhookSignature::normalizeSecrets($rawSecret);

            if ($secrets !== []) {
                return $secrets[0];
            }
        } elseif (is_array($rawSecret)) {
            $secrets = WebhookSignature::normalizeSecrets(array_values(array_filter($rawSecret, is_string(...))));

            if ($secrets !== []) {
                return $secrets[0];
            }
        }

        $testSecret = 'whsk_payrex_testing';

        $config->set('payrex.webhook.secret', $testSecret);
        app()->forgetInstance(VerifyWebhookSignature::class);
        app()->forgetInstance(PayrexClient::class);
        Payrex::clearResolvedInstance(PayrexClient::class);

        return $testSecret;
    }
}
