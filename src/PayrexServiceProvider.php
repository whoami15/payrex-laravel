<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Closure;
use Composer\InstalledVersions;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\View\Compilers\BladeCompiler;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Commands\WebhookCreateCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookDeleteCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookListCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookTestCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookToggleCommand;
use LegionHQ\LaravelPayrex\Commands\WebhookUpdateCommand;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use LegionHQ\LaravelPayrex\Support\PayrexScripts;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;
use ReflectionClass;
use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Stringable;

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
            ])
            ->hasInstallCommand(function (InstallCommand $command): void {
                $command
                    ->publishConfigFile()
                    ->publishMigrations()
                    ->askToRunMigrations()
                    ->askToStarRepoOnGitHub('whoami15/payrex-laravel');
            });
    }

    /**
     * Conditionally load the webhook route after the package boots, and describe the package in `php artisan about`.
     */
    public function packageBooted(): void
    {
        if ($this->configWebhookEnabled()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/webhook.php');
        }

        if ($this->app->runningInConsole()) {
            AboutCommand::add('Payrex', fn (): array => $this->aboutSection());
        }

        $this->callAfterResolving('blade.compiler', function (BladeCompiler $blade): void {
            $blade->directive('payrexScripts', static function (string $expression): string {
                $expression = trim($expression);

                if ($expression === '') {
                    return PayrexScripts::render();
                }

                return sprintf('<?php echo \%s::render(%s); ?>', PayrexScripts::class, $expression);
            });
        });
    }

    /**
     * Register the PayRex client and webhook middleware bindings.
     */
    public function packageRegistered(): void
    {
        $this->app->scoped(Transport::class, function (Application $app): Transport {
            if ($app->bound(PayrexFake::class)) {
                return $app->make(PayrexFake::class);
            }

            return new HttpTransport(
                secretKey: trim($this->configString('payrex.secret_key', '')),
                baseUrl: $this->configNonEmptyString('payrex.api_base_url', 'https://api.payrexhq.com'),
                timeout: max(1, $this->configInt('payrex.timeout', 30)),
                connectTimeout: max(1, $this->configInt('payrex.connect_timeout', 30)),
                retries: max(0, $this->configInt('payrex.retries', 0)),
                retryDelay: max(0, $this->configInt('payrex.retry_delay', 100)),
            );
        });

        $this->app->scoped(PayrexClient::class, fn (Application $app): PayrexClient => new PayrexClient(
            transport: $app->make(Transport::class),
            currency: $this->configNonEmptyString('payrex.currency', 'PHP'),
            webhookSecret: $this->configWebhookSecret(),
            webhookTolerance: $this->configInt('payrex.webhook.tolerance', 300),
            publicKey: trim($this->configString('payrex.public_key', '')),
        ));

        $this->app->alias(PayrexClient::class, 'payrex');

        $this->app->scoped(VerifyWebhookSignature::class, fn (): VerifyWebhookSignature => new VerifyWebhookSignature(
            webhookSecret: $this->configWebhookSecret(),
            tolerance: $this->configInt('payrex.webhook.tolerance', 300),
        ));

        $this->app->bind(WebhookController::class, function (Application $app): WebhookController {
            $deduplicate = $this->configBool('payrex.webhook.deduplicate', true);
            $cacheStore = $this->configNullableString('payrex.webhook.cache_store');
            $jobClass = $this->configNullableString('payrex.webhook.job') ?? ProcessWebhook::class;

            if (! is_a($jobClass, ProcessWebhook::class, true) || ! (new ReflectionClass($jobClass))->isInstantiable()) {
                throw new InvalidArgumentException("Configured payrex.webhook.job [{$jobClass}] must be an instantiable ".ProcessWebhook::class.' subclass.');
            }

            /** @var class-string<ProcessWebhook> $jobClass */
            return new WebhookController(
                cache: $deduplicate ? $app->make(CacheFactory::class)->store($cacheStore) : null,
                deduplicate: $deduplicate,
                deduplicationTtl: max(1, $this->configInt('payrex.webhook.deduplication_ttl', WebhookController::DEFAULT_DEDUPLICATION_TTL)),
                processingTtl: max(1, $this->configInt('payrex.webhook.processing_ttl', WebhookController::DEFAULT_PROCESSING_TTL)),
                queue: $this->configWebhookQueue(),
                queueConnection: $this->configNullableString('payrex.webhook.queue_connection'),
                cacheStore: $cacheStore,
                jobClass: $jobClass,
                dispatcher: $app->make(Dispatcher::class),
            );
        });
    }

    /**
     * Normalize a configured webhook route path, falling back to "payrex/webhook" when blank or non-scalar.
     *
     * @internal Shared by routes/webhook.php and Testing\InteractsWithPayrex.
     */
    public static function normalizeWebhookPath(mixed $path): string
    {
        if (! is_scalar($path) && ! $path instanceof Stringable) {
            return 'payrex/webhook';
        }

        $trimmed = trim((string) $path);

        return $trimmed === '' ? 'payrex/webhook' : $trimmed;
    }

    /**
     * Normalize configured extra webhook middleware into a list of non-empty middleware strings.
     *
     * @internal Shared by routes/webhook.php and Testing\InteractsWithPayrex.
     *
     * @return list<string>
     */
    public static function normalizeWebhookMiddleware(mixed $middleware): array
    {
        $items = is_array($middleware) ? $middleware : [$middleware];
        $normalized = [];

        foreach ($items as $item) {
            if (! is_string($item) && ! $item instanceof Stringable) {
                continue;
            }

            $trimmed = trim((string) $item);

            if ($trimmed === '' || $trimmed === VerifyWebhookSignature::class) {
                continue;
            }

            $normalized[] = $trimmed;
        }

        return array_values(array_unique($normalized));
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
        $secretKeyMode = $this->keyMode(trim($this->configString('payrex.secret_key', '')), 'sk');
        $publicKeyMode = $this->keyMode(trim($this->configString('payrex.public_key', '')), 'pk');
        $webhookEnabled = $this->configWebhookEnabled();
        $webhookPath = ltrim($this->configNonEmptyString('payrex.webhook.path', 'payrex/webhook'), '/');
        $webhookSecretSet = WebhookSignature::normalizeSecrets($this->configWebhookSecret()) !== [];
        $deduplicate = $this->configBool('payrex.webhook.deduplicate', true);
        $cacheStore = $this->configNullableString('payrex.webhook.cache_store') ?? $this->configNonEmptyString('cache.default', 'file');
        $webhookQueue = $this->configWebhookQueue();
        $webhookQueueConnection = $this->configNullableString('payrex.webhook.queue_connection');
        $retries = max(0, $this->configInt('payrex.retries', 0));

        $queueLabel = match (true) {
            is_string($webhookQueue) && $webhookQueueConnection !== null => "{$webhookQueueConnection}:{$webhookQueue}",
            is_string($webhookQueue) => $webhookQueue,
            $webhookQueue === true && $webhookQueueConnection !== null => "{$webhookQueueConnection}:default",
            $webhookQueue === true => 'default',
            default => null,
        };

        return [
            'Version' => $this->packageVersion() ?? 'unknown',
            'Secret Key' => $secretKeyMode,
            'Public Key' => AboutCommand::format(
                $publicKeyMode,
                console: fn (): string => $this->keyModesDiffer($secretKeyMode, $publicKeyMode)
                    ? "<fg=red;options=bold>{$publicKeyMode}, but the secret key is {$secretKeyMode}</>"
                    : $publicKeyMode,
            ),
            'Currency' => $this->configNonEmptyString('payrex.currency', 'PHP'),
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
            'Webhook Processing' => AboutCommand::format(
                is_string($webhookQueue) ? $webhookQueue : ($webhookQueue === true ? 'queued' : 'sync'),
                console: fn (): string => $queueLabel !== null ? "QUEUED ({$queueLabel})" : 'SYNC',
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
     * Read a non-empty trimmed string config value, falling back to $default when blank (for example an empty .env value).
     */
    protected function configNonEmptyString(string $key, string $default): string
    {
        $value = trim($this->configString($key, $default));

        return $value === '' ? $default : $value;
    }

    /**
     * Read an integer config value, accepting integer strings from .env and rejecting floats or overflow values.
     */
    protected function configInt(string $key, int $default): int
    {
        $value = config($key, $default);

        if (is_int($value)) {
            return $value;
        }

        if (! is_string($value)) {
            return $default;
        }

        $integer = filter_var(trim($value), FILTER_VALIDATE_INT);

        return $integer === false ? $default : $integer;
    }

    /**
     * Read a boolean config value, accepting "true", "false", "1" and "0" from .env and falling back on blank strings.
     */
    protected function configBool(string $key, bool $default): bool
    {
        $value = config($key, $default);

        if (is_bool($value)) {
            return $value;
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    /**
     * Read a nullable string config value, treating blank values as null.
     */
    protected function configNullableString(string $key): ?string
    {
        $value = config($key);

        if (! is_scalar($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed === '' ? null : $trimmed;
    }

    /**
     * Determine whether the built-in webhook route should be enabled.
     *
     * Honors an explicit boolean/string payrex.webhook.enabled value; when null
     * or blank, auto-enables whenever at least one webhook secret is configured.
     */
    protected function configWebhookEnabled(): bool
    {
        $value = config('payrex.webhook.enabled');

        if ($value !== null && (! is_string($value) || trim($value) !== '')) {
            return $this->configBool('payrex.webhook.enabled', false);
        }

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

    /**
     * Read the configured webhook queue setting: null/false for sync, true for default queue, or a queue name.
     */
    protected function configWebhookQueue(): bool|string|null
    {
        $value = config('payrex.webhook.queue');

        if ($value === null || $value === false) {
            return null;
        }

        if ($value === true) {
            return true;
        }

        if (! is_scalar($value)) {
            return null;
        }

        $string = trim((string) $value);

        if ($string === '' || strtolower($string) === 'false' || $string === '0') {
            return null;
        }

        if (strtolower($string) === 'true' || $string === '1') {
            return true;
        }

        return $string;
    }
}
