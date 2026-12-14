<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests;

use ErrorException;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Testing\InteractsWithPayrex;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;

class TestCase extends Orchestra
{
    use InteractsWithPayrex;
    use WithWorkbench;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('payrex.secret_key', 'sk_test_12345');
        $app['config']->set('payrex.public_key', 'pk_test_12345');
        $app['config']->set('payrex.webhook.enabled', true);
        $app['config']->set('payrex.webhook.secret', 'whsk_test_secret');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        $this->failOnPackageDeprecations();
    }

    /**
     * Turn a deprecation raised in src/ into an exception, so CI on the newest PHP fails on it.
     *
     * Laravel's error handler drops deprecations while tests run, so PHPUnit's
     * failOnDeprecation never sees them. A deprecation raised in vendor code
     * still goes to Laravel's handler and is dropped as before.
     */
    protected function failOnPackageDeprecations(): void
    {
        $source = dirname(__DIR__).'/src/';
        $previous = null;

        $previous = set_error_handler(function (int $level, string $message, string $file = '', int $line = 0) use (&$previous, $source): bool {
            if (in_array($level, [E_DEPRECATED, E_USER_DEPRECATED], true)) {
                if (str_starts_with($file, $source)) {
                    throw new ErrorException($message, 0, $level, $file, $line);
                }
            }

            if (! is_callable($previous)) {
                return false;
            }

            return $previous($level, $message, $file, $line) !== false;
        });
    }
}
