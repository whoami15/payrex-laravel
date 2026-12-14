<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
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
     * Conditionally load the webhook route after the package boots, and describe the package in `php artisan about`.
     */
    public function packageBooted(): void
    {
        if ($this->configBool('payrex.webhook.enabled', false)) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        }

        if ($this->app->runningInConsole()) {
            AboutCommand::add('Payrex', fn (): array => $this->aboutSection());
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

        $this->app->singleton(VerifyWebhookSignature::class, fn (): VerifyWebhookSignature => new VerifyWebhookSignature(
            webhookSecret: $this->configString('payrex.webhook.secret', ''),
            tolerance: $this->configInt('payrex.webhook.tolerance', 300),
        ));

        $this->app->bind(WebhookController::class, fn (Application $app): WebhookController => new WebhookController(
            cache: $app->make(Repository::class),
            deduplicate: $this->configBool('payrex.webhook.deduplicate', true),
        ));
    }

    /**
     * Describe the configuration for `php artisan about`, without showing a key.
     *
     * The section is named Payrex so `about --json` keys it `payrex`, like the config.
     *
     * @return array<string, string|Closure(bool): mixed>
     */
    protected function aboutSection(): array
    {
        $secretKeyMode = $this->keyMode($this->configString('payrex.secret_key', ''), 'sk');
        $publicKeyMode = $this->keyMode($this->configString('payrex.public_key', ''), 'pk');
        $webhookEnabled = $this->configBool('payrex.webhook.enabled', false);
        $webhookPath = ltrim($this->configString('payrex.webhook.path', 'payrex/webhook'), '/');
        $webhookSecretSet = $this->configString('payrex.webhook.secret', '') !== '';
        $deduplicate = $this->configBool('payrex.webhook.deduplicate', true);
        $cacheStore = $this->configString('cache.default', 'file');
        $retries = $this->configInt('payrex.retries', 0);

        return [
            'Version' => $this->packageVersion() ?? 'unknown',
            'Secret Key' => $secretKeyMode,
            'Public Key' => AboutCommand::format(
                $publicKeyMode,
                console: fn (): string => $this->keyModesDiffer($secretKeyMode, $publicKeyMode)
                    ? "<fg=red;options=bold>{$publicKeyMode}, but the secret key is {$secretKeyMode}</>"
                    : $publicKeyMode,
            ),
            'Currency' => $this->configString('payrex.currency', 'PHP'),
            'Webhook Route' => AboutCommand::format(
                $webhookEnabled,
                console: fn (): string => $webhookEnabled ? "POST /{$webhookPath}" : 'OFF',
            ),
            'Webhook Secret' => AboutCommand::format(
                $webhookSecretSet,
                console: fn (): string => $webhookSecretSet ? 'SET' : '<fg=yellow;options=bold>NOT SET</>',
            ),
            'Webhook Deduplication' => AboutCommand::format(
                $deduplicate,
                console: fn (): string => $deduplicate ? "ON ({$cacheStore} cache)" : 'OFF',
            ),
            'GET Retries' => AboutCommand::format($retries, console: fn (): string => (string) $retries),
        ];
    }

    /**
     * Get the mode a PayRex key works in, read from its prefix.
     */
    protected function keyMode(string $key, string $prefix): string
    {
        if ($key === '') {
            return 'not set';
        }

        if (str_starts_with($key, "{$prefix}_test_")) {
            return 'test';
        }

        if (str_starts_with($key, "{$prefix}_live_")) {
            return 'live';
        }

        return 'unrecognized';
    }

    /**
     * Determine if the secret key and the public key are set for different modes, such as a live secret key with a test public key.
     */
    protected function keyModesDiffer(string $secretKeyMode, string $publicKeyMode): bool
    {
        if (! in_array($secretKeyMode, ['test', 'live'], true)) {
            return false;
        }

        if (! in_array($publicKeyMode, ['test', 'live'], true)) {
            return false;
        }

        return $secretKeyMode !== $publicKeyMode;
    }

    /**
     * Get the installed version of the package, or null when Composer does not know it.
     */
    protected function packageVersion(): ?string
    {
        if (! InstalledVersions::isInstalled('legionhq/laravel-payrex')) {
            return null;
        }

        return InstalledVersions::getPrettyVersion('legionhq/laravel-payrex');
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
