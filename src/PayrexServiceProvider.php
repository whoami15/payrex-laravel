<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Commands\WebhookCreateCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookDeleteCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookListCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookTestCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookToggleCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookUpdateCommand;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class PayrexServiceProvider extends PackageServiceProvider
{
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
            ])
            ->hasInstallCommand(function (InstallCommand $command): void {
                $command
                    ->publishConfigFile()
                    ->publishMigrations()
                    ->askToRunMigrations()
                    ->askToStarRepoOnGitHub('whoami15/payrex-laravel');
            });
    }

    public function packageBooted(): void
    {
        if ($this->configWebhookEnabled()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        }

        if ($this->app->runningInConsole()) {
            AboutCommand::add('Payrex', fn (): array => [
                'Version' => HttpTransport::packageVersion(),
                'Secret Key' => $this->keyMode($this->configString('payrex.secret_key'), 'sk'),
                'Public Key' => $this->keyMode($this->configString('payrex.public_key'), 'pk'),
                'Webhook Route' => $this->configWebhookEnabled() ? 'POST /'.ltrim($this->configString('payrex.webhook.path', 'payrex/webhook'), '/') : 'OFF',
                'Webhook Secret' => $this->hasWebhookSecret() ? 'SET' : 'NOT SET',
            ]);
        }
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(Transport::class, function (Application $app): Transport {
            if ($app->bound(PayrexFake::class)) {
                return $app->make(PayrexFake::class);
            }

            return new HttpTransport(
                secretKey: $this->configString('payrex.secret_key'),
                baseUrl: $this->configString('payrex.api_base_url', 'https://api.payrexhq.com'),
                timeout: $this->configInt('payrex.timeout', 30),
                connectTimeout: $this->configInt('payrex.connect_timeout', 30),
                retries: $this->configInt('payrex.retries', 0),
                retryDelay: $this->configInt('payrex.retry_delay', 100),
            );
        });

        $this->app->scoped(PayrexClient::class, fn (Application $app): PayrexClient => new PayrexClient(
            transport: $app->make(Transport::class),
            currency: $this->configString('payrex.currency', 'PHP'),
            webhookSecret: $this->configWebhookSecret(),
            webhookTolerance: $this->configInt('payrex.webhook.tolerance', 300),
            publicKey: $this->configString('payrex.public_key'),
        ));

        $this->app->alias(PayrexClient::class, 'payrex');

        $this->app->scoped(VerifyWebhookSignature::class, fn (): VerifyWebhookSignature => new VerifyWebhookSignature(
            webhookSecret: $this->configWebhookSecret(),
            tolerance: $this->configInt('payrex.webhook.tolerance', 300),
        ));

        $this->app->bind(WebhookController::class, function (Application $app): WebhookController {
            $cacheStore = $this->configString('payrex.webhook.cache_store') ?: null;

            // Laravel's null store keeps nothing, so every delivery is handled
            if (! $this->configBool('payrex.webhook.deduplicate', true)) {
                $cacheStore = 'null';
            }

            return new WebhookController($app->make(CacheFactory::class)->store($cacheStore));
        });
    }

    /**
     * Describe a key for `php artisan about` without showing it.
     */
    protected function keyMode(string $key, string $prefix): string
    {
        return match (true) {
            $key === '' => 'NOT SET',
            str_starts_with($key, "{$prefix}_test_") => 'TEST',
            str_starts_with($key, "{$prefix}_live_") => 'LIVE',
            default => 'UNRECOGNIZED',
        };
    }

    /**
     * Read a text setting. An empty one, such as `PAYREX_CURRENCY=` in .env, means the default.
     */
    protected function configString(string $key, string $default = ''): string
    {
        $value = config($key);
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? $default : $text;
    }

    /**
     * Read a whole number of 0 or more. An empty setting, such as `PAYREX_TIMEOUT=` in .env, means the default.
     */
    protected function configInt(string $key, int $default): int
    {
        $value = config($key);

        if (blank($value)) {
            return $default;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);

        if ($integer === false) {
            throw new InvalidArgumentException("The config value [{$key}] must be a whole number of 0 or more.");
        }

        return $integer;
    }

    /**
     * Read a true or false setting, which .env can also hold as "1", "0", "on" or "off".
     */
    protected function configBool(string $key, bool $default): bool
    {
        $value = config($key);

        if (blank($value)) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE)
            ?? throw new InvalidArgumentException("The config value [{$key}] must be true or false.");
    }

    /**
     * Determine whether to register the built-in webhook route. Unless the config decides, a webhook secret turns it on.
     */
    protected function configWebhookEnabled(): bool
    {
        return $this->configBool('payrex.webhook.enabled', default: $this->hasWebhookSecret());
    }

    protected function hasWebhookSecret(): bool
    {
        return WebhookSignature::normalizeSecrets($this->configWebhookSecret()) !== [];
    }

    /**
     * Read the configured webhook secret(s), accepting a string or a list of strings.
     *
     * @return string|array<int, string>
     */
    protected function configWebhookSecret(): string|array
    {
        $value = config('payrex.webhook.secret', '');

        if (is_array($value)) {
            return array_values(array_map(
                static fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
                $value,
            ));
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
