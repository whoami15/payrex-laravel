<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\InteractsWithPayrex;
use LegionHQ\LaravelPayrex\Tests\TestCase;

/** The variables the examples use without defining them. */
const EXAMPLE_VARIABLES = [
    'amount' => 'int',
    'billingStatement' => '\\'.BillingStatement::class,
    'customerId' => 'string',
    'event' => '\\'.SetupIntentSucceeded::class,
    'exception' => '\\'.PayrexApiException::class,
    'id' => 'string',
    'invoice' => '\\'.Order::class,
    'method' => 'string',
    'order' => '\\'.Order::class,
    'payment' => '\\'.Payment::class,
    'paymentIntent' => '\\'.PaymentIntent::class,
    'payoutId' => 'string',
    'payrex' => '\\'.PayrexClient::class,
    'request' => '\\'.Request::class,
    'tenant' => '\\'.Tenant::class,
    'user' => '\\'.User::class,
];

/**
 * Get each PHP code block of a document as a file, on the lines it has in the document.
 *
 * @return array<string, string>
 */
function exampleBlocks(string $document, string $namespace): array
{
    $variables = collect(EXAMPLE_VARIABLES)
        ->map(fn (string $type, string $name): string => "/** @var {$type} \${$name} */ \${$name} = app();")
        ->implode(' ');

    preg_match_all('/^```php\n(.*?)^```$/ms', $document, $blocks, PREG_OFFSET_CAPTURE);
    $files = [];

    foreach ($blocks[1] as [$code, $offset]) {
        $linesBefore = substr_count($document, "\n", 0, $offset);
        $files["block-{$linesBefore}"] = "<?php namespace {$namespace}\\Block{$linesBefore}; {$variables}".str_repeat("\n", $linesBefore).$code;
    }

    return $files;
}

/**
 * Get the expressions in the sentences of a document, such as `$payment->isPaid()`, as one file, on the lines they have in the document.
 */
function exampleSentences(string $document, string $namespace): string
{
    $sentences = (string) preg_replace_callback('/^```.*?^```$/ms', fn (array $block): string => str_repeat("\n", substr_count($block[0], "\n")), $document);

    $expressions = array_map(function (string $line): string {
        preg_match_all('/`((?:\$\w+\??->|[A-Z]\w+::)[^`]+)`/', $line, $matches);

        return implode(' ', array_map(fn (string $code): string => "{$code};", array_filter($matches[1], isPhpExpression(...))));
    }, explode("\n", $sentences));

    $imports = collect([...packageClasses(), Context::class, DB::class, Number::class, Order::class, Request::class, User::class, ValidationException::class])
        ->map(fn (string $class): string => "use {$class};")
        ->implode(' ');

    $parameters = collect(EXAMPLE_VARIABLES)
        ->map(fn (string $type, string $name): string => "{$type} \${$name}")
        ->implode(', ');

    return "<?php namespace {$namespace}; {$imports} final class Sentences extends \\".TestCase::class
        .' { use \\'.InteractsWithPayrex::class."; public function examples({$parameters}): void {"
        .implode("\n", $expressions).'}}';
}

/**
 * Tell PHP from a placeholder, such as `Payrex::<resource>()` or `fn ($billable) => …`.
 */
function isPhpExpression(string $code): bool
{
    try {
        token_get_all("<?php {$code};", TOKEN_PARSE);
    } catch (ParseError) {
        return false;
    }

    return ! str_contains($code, '…');
}

it('has only examples that PHPStan accepts', function () {
    $package = dirname(__DIR__, 2);
    $files = new Filesystem;

    $files->deleteDirectory("{$package}/build/examples");

    foreach (documentPaths() as $path) {
        $document = $files->get("{$package}/{$path}");
        $namespace = Str::studly(preg_replace('/\W+/', ' ', $path));
        $directory = "{$package}/build/examples/{$path}";

        $files->ensureDirectoryExists($directory);

        foreach ([...exampleBlocks($document, $namespace), 'sentences' => exampleSentences($document, $namespace)] as $name => $code) {
            $files->put("{$directory}/{$name}.php", $code);
        }
    }

    $result = Process::path($package)->run([
        PHP_BINARY, 'vendor/bin/phpstan', 'analyse',
        '--configuration=tests/Examples/phpstan.neon.dist', '--error-format=raw', '--no-progress', '--memory-limit=1G',
    ]);

    expect($result->exitCode())->toBe(0, $result->output().$result->errorOutput());
});
