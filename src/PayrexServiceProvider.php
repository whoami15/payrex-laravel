<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use LegionHQ\LaravelPayrex\Commands\WebhookCreateCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookDeleteCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookListCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookTestCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookToggleCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookUpdateCommand;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class PayrexServiceProvider extends PackageServiceProvider
{
    /**
     * Configure the PayRex package resources and routes.
     */
    public function configurePackage(Package $package): void
    {
        $package
            ->name('payrex')
            ->hasConfigFile()
            ->hasMigration('add_payrex_customer_id_column')
            ->hasCommands([
                WebhookCreateCommand::class,
                WebhookDeleteCommand::class,
                WebhookListCommand::class,
                WebhookTestCommand::class,
                WebhookToggleCommand::class,
                WebhookUpdateCommand::class,
            ]);
    }

    /**
     * Conditionally load the webhook route after the package boots.
     */
    public function packageBooted(): void
    {
        if (config('payrex.webhook.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        }
    }

    /**
     * Register the PayRex client singleton and webhook middleware.
     */
    public function packageRegistered(): void
    {
        $this->app->singleton(Transport::class, fn (): HttpTransport => new HttpTransport(
            secretKey: $this->configString('payrex.secret_key', ''),
            baseUrl: $this->configString('payrex.api_base_url', 'https://api.payrexhq.com'),
            timeout: $this->configInt('payrex.timeout', 30),
            connectTimeout: $this->configInt('payrex.connect_timeout', 30),
            retries: $this->configInt('payrex.retries', 0),
            retryDelay: $this->configInt('payrex.retry_delay', 100),
        ));

        $this->app->singleton(PayrexClient::class, fn (Application $app): PayrexClient => new PayrexClient(
            transport: $app->make(Transport::class),
            currency: $this->configString('payrex.currency', 'PHP'),
            webhookSecret: $this->configString('payrex.webhook.secret', ''),
            webhookTolerance: $this->configInt('payrex.webhook.tolerance', 300),
        ));

        $this->app->alias(PayrexClient::class, 'payrex');

        $this->app->singleton(VerifyWebhookSignature::class, function () {
            return new VerifyWebhookSignature(
                webhookSecret: $this->configString('payrex.webhook.secret', ''),
                tolerance: $this->configInt('payrex.webhook.tolerance', 300),
            );
        });

        $this->app->bind(WebhookController::class, function (Application $app) {
            return new WebhookController(
                cache: $app->make(Repository::class),
                deduplicate: $this->configBool('payrex.webhook.deduplicate', true),
            );
        });
    }

    /**
     * Read a string config value; values from .env arrive as strings.
     */
    protected function configString(string $key, string $default): string
    {
        $value = config($key, $default);

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * Read an integer config value, accepting numeric strings from .env.
     */
    protected function configInt(string $key, int $default): int
    {
        $value = config($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * Read a boolean config value, accepting "true", "false", "1" and "0" from .env.
     */
    protected function configBool(string $key, bool $default): bool
    {
        $value = config($key, $default);

        return is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }
}
