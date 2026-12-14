<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Tests\TestCase;
use Symfony\Component\VarDumper\Cloner\VarCloner;
use Symfony\Component\VarDumper\Dumper\CliDumper;

uses(TestCase::class)->in('Feature', 'Unit');

function loadFixture(string $path): array
{
    return json_decode(file_get_contents(__DIR__.'/fixtures/'.$path), true, 512, JSON_THROW_ON_ERROR);
}

/**
 * Get the arguments in the stack traces of an exception and its previous ones as an error tracker stores them: every text, and what the HTTP objects hold.
 */
function textInTraceArguments(Throwable $exception): string
{
    $arguments = [];

    for ($current = $exception; $current !== null; $current = $current->getPrevious()) {
        $arguments = [...$arguments, ...Arr::flatten(array_column($current->getTrace(), 'args'))];
    }

    return implode("\n", array_map(fn (mixed $argument): string => match (true) {
        is_string($argument) => $argument,
        $argument instanceof Response, $argument instanceof Throwable => dumpToText($argument),
        default => '',
    }, $arguments));
}

function dumpToText(mixed $value): string
{
    return (string) (new CliDumper)->dump((new VarCloner)->cloneVar($value), true);
}

/**
 * @return array<int, class-string>
 */
function packageClasses(): array
{
    $source = dirname(__DIR__).'/src/';

    return collect((new Filesystem)->allFiles($source))
        ->map(fn (SplFileInfo $file): string => 'LegionHQ\\LaravelPayrex\\'.Str::of($file->getPathname())->after($source)->before('.php')->replace('/', '\\'))
        ->values()
        ->all();
}

/**
 * Get the paths of the documents whose examples and names the tests check: the README and the Laravel Boost files.
 *
 * @return array<int, string>
 */
function documentPaths(): array
{
    $package = dirname(__DIR__).'/';

    return collect((new Filesystem)->allFiles("{$package}resources/boost"))
        ->map(fn (SplFileInfo $file): string => Str::after($file->getPathname(), $package))
        ->prepend('README.md')
        ->values()
        ->all();
}

function buildWebhookSignature(string $payload, string $secret, ?int $timestamp = null, bool $useLive = false): string
{
    $timestamp ??= Carbon::now()->getTimestamp();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, $secret);

    if ($useLive) {
        return "t={$timestamp},te=,li={$signature}";
    }

    return "t={$timestamp},te={$signature},li=";
}
