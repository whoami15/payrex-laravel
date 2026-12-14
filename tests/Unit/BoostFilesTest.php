<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\InteractsWithPayrex;
use Symfony\Component\Yaml\Yaml;

dataset('boost files', [
    'guidelines' => 'resources/boost/guidelines/core.blade.php',
    'skill' => 'resources/boost/skills/payrex-development/SKILL.md',
]);

/**
 * Read a Boost file, with a call chain that continues on the next line joined into one line.
 */
function boostFile(string $path): string
{
    $text = (string) file_get_contents(dirname(__DIR__, 2).'/'.$path);

    return (string) preg_replace('/\s*\n\s*(\??->)/', '$1', $text);
}

/**
 * Map the short name of every package class to its full name.
 *
 * @return array<string, class-string>
 */
function boostPackageClasses(): array
{
    $source = dirname(__DIR__, 2).'/src/';
    $classes = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source)) as $file) {
        if (! str_ends_with($file->getFilename(), '.php')) {
            continue;
        }

        $class = 'LegionHQ\\LaravelPayrex\\'.str_replace(['/', '.php'], ['\\', ''], substr($file->getPathname(), strlen($source)));
        $classes[class_basename($class)] = $class;
    }

    return $classes;
}

/**
 * The package type each variable of the Boost files holds. An assignment to one is checked against this list,
 * and an assignment of a package object to a variable missing from it fails, so every member read is checked.
 *
 * @return array<string, class-string>
 */
function boostVariables(): array
{
    return [
        'payrex' => PayrexClient::class,
        'paymentIntent' => PaymentIntent::class,
        'payment' => Payment::class,
        'billingStatement' => BillingStatement::class,
        'setupIntent' => SetupIntent::class,
        'session' => CheckoutSession::class,
        'refund' => Refund::class,
        'customer' => Customer::class,
        'page' => PayrexCollection::class,
        'paginator' => PayrexCursorPaginator::class,
        'user' => HasPayrexCustomer::class,
        'event' => PayrexEvent::class,
        'exception' => PayrexApiException::class,
    ];
}

/**
 * Get the arguments of the call whose opening parenthesis is at $open, and the position of its closing parenthesis.
 *
 * @return array{0: list<string>, 1: int}
 */
function boostArguments(string $text, int $open): array
{
    $depth = 0;
    $quote = null;
    $argument = '';
    $arguments = [];

    for ($index = $open; $index < strlen($text); $index++) {
        $character = $text[$index];

        if ($quote !== null) {
            $argument .= $character;
            $quote = $character === $quote && $text[$index - 1] !== '\\' ? null : $quote;

            continue;
        }

        if ($character === "'" || $character === '"') {
            $quote = $character;
        }

        if (in_array($character, ['(', '[', '{'], true)) {
            $depth++;

            if ($depth === 1) {
                continue;
            }
        }

        if (in_array($character, [')', ']', '}'], true)) {
            $depth--;

            if ($depth === 0) {
                $arguments[] = $argument;

                return [$arguments, $index];
            }
        }

        if ($character === ',' && $depth === 1) {
            $arguments[] = $argument;
            $argument = '';

            continue;
        }

        $argument .= $character;
    }

    return [$arguments, strlen($text) - 1];
}

/**
 * Get the names of the named arguments of the call whose opening parenthesis is at $open.
 *
 * @return list<string>
 */
function boostNamedArguments(string $text, int $open): array
{
    $names = [];

    foreach (boostArguments($text, $open)[0] as $argument) {
        if (preg_match('/^\s*([a-zA-Z_]\w*)\s*:(?!:)/', $argument, $matches) === 1) {
            $names[] = $matches[1];
        }
    }

    return $names;
}

/**
 * Describe what is wrong with a call: a method that does not exist, or a named argument it does not take.
 *
 * @param  class-string  $class
 * @return list<string>
 */
function boostCallProblems(string $class, string $method, string $text, int $open): array
{
    if (! method_exists($class, $method)) {
        return ["{$method}() is not a method of {$class}"];
    }

    $parameters = array_map(
        fn (ReflectionParameter $parameter): string => $parameter->getName(),
        (new ReflectionMethod($class, $method))->getParameters(),
    );

    return array_values(array_map(
        fn (string $name): string => "{$class}::{$method}() has no parameter named {$name}",
        array_diff(boostNamedArguments($text, $open), $parameters),
    ));
}

/**
 * Get the package class a method returns or a property holds, or null when it is not one whose members can be checked.
 *
 * PayrexObject is the declared type of a generic return, such as an event's data(), so its members are not checked.
 *
 * @param  class-string  $class
 * @return class-string|null
 */
function boostPackageType(?ReflectionType $type, string $class): ?string
{
    if (! $type instanceof ReflectionNamedType) {
        return null;
    }

    $name = in_array($type->getName(), ['self', 'static'], true) ? $class : $type->getName();

    if (! str_starts_with($name, 'LegionHQ\\LaravelPayrex\\')) {
        return null;
    }

    if (in_array($name, [PayrexObject::class, DataObject::class], true)) {
        return null;
    }

    return class_exists($name) || trait_exists($name) ? $name : null;
}

/**
 * Follow the method calls and property reads that start at $offset on a value of $class.
 *
 * A trait stands for a model that uses it. Every method of HasPayrexCustomer has "Payrex" in its name,
 * so a call without it, such as update(), and a property, an attribute, are the model's own.
 *
 * @param  class-string|null  $class
 * @return array{problems: list<string>, class: class-string|null, members: int}
 */
function boostChain(string $text, int $offset, ?string $class): array
{
    $problems = [];
    $members = 0;

    while ($class !== null && preg_match('/\G\??->(\w+)(\()?/', $text, $match, 0, $offset) === 1) {
        $member = $match[1];
        $offset += strlen($match[0]);

        if (trait_exists($class) && (! isset($match[2]) || ! str_contains(strtolower($member), 'payrex'))) {
            return ['problems' => $problems, 'class' => null, 'members' => $members];
        }

        $members++;

        if (isset($match[2])) {
            $open = $offset - 1;
            $problems = [...$problems, ...boostCallProblems($class, $member, $text, $open)];

            if (! method_exists($class, $member)) {
                return ['problems' => $problems, 'class' => null, 'members' => $members];
            }

            $offset = boostArguments($text, $open)[1] + 1;
            $class = boostPackageType((new ReflectionMethod($class, $member))->getReturnType(), $class);

            continue;
        }

        if (! property_exists($class, $member)) {
            $problems[] = "{$class} has no property {$member}";

            return ['problems' => $problems, 'class' => null, 'members' => $members];
        }

        $class = boostPackageType((new ReflectionProperty($class, $member))->getType(), $class);
    }

    return ['problems' => $problems, 'class' => $class, 'members' => $members];
}

/**
 * Follow the chain that starts at $offset with a static call, a variable from boostVariables(), or `$this->` in a test.
 *
 * @return array{problems: list<string>, class: class-string|null, members: int}|null Null when the root is not a package one
 */
function boostChainAt(string $text, int $offset): ?array
{
    if (preg_match('/\G\$this(?=->\w*Payrex\w*\()/', $text, $match, 0, $offset) === 1) {
        return boostChain($text, $offset + strlen($match[0]), InteractsWithPayrex::class);
    }

    if (preg_match('/\G\$(\w+)(?=\??->)/', $text, $match, 0, $offset) === 1) {
        $class = boostVariables()[$match[1]] ?? null;

        return $class === null ? null : boostChain($text, $offset + strlen($match[0]), $class);
    }

    if (preg_match('/\G([A-Z]\w+)::(\w+)(\()?/', $text, $match, 0, $offset) !== 1) {
        return null;
    }

    [$name, $member, $isCall] = [$match[1], $match[2], isset($match[3])];
    $classes = [...boostPackageClasses(), 'User' => HasPayrexCustomer::class];

    $class = match (true) {
        $name === 'Payrex' => method_exists(Payrex::class, $member) ? Payrex::class : PayrexClient::class,
        isset($classes[$name]) => $classes[$name],
        default => null,
    };

    if ($class === null) {
        return null;
    }

    if (! $isCall) {
        $exists = $member === 'class' || defined("{$class}::{$member}");

        return ['problems' => $exists ? [] : ["{$class}::{$member} does not exist"], 'class' => null, 'members' => 1];
    }

    $open = $offset + strlen($match[0]) - 1;
    $problems = boostCallProblems($class, $member, $text, $open);

    if (! method_exists($class, $member)) {
        return ['problems' => $problems, 'class' => null, 'members' => 1];
    }

    $chain = boostChain(
        $text,
        boostArguments($text, $open)[1] + 1,
        boostPackageType((new ReflectionMethod($class, $member))->getReturnType(), $class),
    );

    return ['problems' => [...$problems, ...$chain['problems']], 'class' => $chain['class'], 'members' => $chain['members'] + 1];
}

it('names only package classes and namespaces that exist', function (string $path) {
    preg_match_all('/LegionHQ\\\\LaravelPayrex\\\\[\w\\\\]+/', boostFile($path), $matches);
    $classes = boostPackageClasses();

    $missing = array_filter(
        array_unique($matches[0]),
        fn (string $name): bool => ! in_array($name, $classes, true)
            && array_filter($classes, fn (string $class): bool => str_starts_with($class, "{$name}\\")) === [],
    );

    expect($matches[0])->not->toBeEmpty()
        ->and($missing)->toBe([]);
})->with('boost files');

it('names, in code and between backticks, only classes that exist or that the files import', function (string $path) {
    $text = boostFile($path);
    $code = '';

    preg_match_all('/```.*?```|`[^`\n]+`/s', $text, $spans);
    preg_match_all('/^use ([\w\\\\]+);$/m', $text, $imports);

    foreach ($spans[0] as $span) {
        $code .= preg_replace(['~//[^\n]*~', '/\'[^\'\n]*\'|"[^"\n]*"/', '/\w+(?:\\\\\w+)+/'], '', $span)."\n";
    }

    preg_match_all('/(?<![\w$>:\\\\-])[A-Z][a-z][A-Za-z0-9]*(?![\w-])/', $code, $names);
    preg_match_all('/\bclass (\w+)/', $code, $declared);

    $known = [
        ...array_keys(boostPackageClasses()),
        ...array_map(class_basename(...), $imports[1]),
        ...$declared[1],
        'Authenticatable', 'Conditionable', 'Http', 'LazyCollection', 'Macroable', 'Order', 'PreventRequestForgery', 'Request', 'RuntimeException', 'ShouldQueue', 'User', 'ValidateCsrfToken', 'ValidationException',
    ];

    expect($names[0])->not->toBeEmpty()
        ->and(array_values(array_unique(array_diff($names[0], $known))))->toBe([]);
})->with('boost files');

it('calls package methods with the arguments they take, and reads properties that exist', function (string $path) {
    $text = boostFile($path);
    $problems = [];
    $members = 0;

    preg_match_all('/\$\w+(?=\??->)|\b[A-Z]\w+::\w+/', $text, $roots, PREG_OFFSET_CAPTURE);

    foreach ($roots[0] as [, $offset]) {
        $chain = boostChainAt($text, $offset);

        if ($chain === null) {
            continue;
        }

        $problems = [...$problems, ...$chain['problems']];
        $members += $chain['members'];
    }

    expect($members)->toBeGreaterThan(10)
        ->and($problems)->toBe([]);
})->with('boost files');

it('assigns each variable the package type the checks read it as', function (string $path) {
    $text = boostFile($path);
    $problems = [];

    preg_match_all('/\$(\w+)\s*=\s*(?=\$|[A-Z])/', $text, $assignments, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);

    foreach ($assignments as $assignment) {
        $variable = $assignment[1][0];
        $class = boostChainAt($text, $assignment[0][1] + strlen($assignment[0][0]))['class'] ?? null;
        $expected = boostVariables()[$variable] ?? null;

        if ($class === null) {
            continue;
        }

        if ($expected === null) {
            $problems[] = "\${$variable} holds a {$class}: add it to boostVariables()";

            continue;
        }

        if (! is_a($class, $expected, true)) {
            $problems[] = "\${$variable} holds a {$class}, but boostVariables() reads it as {$expected}";
        }
    }

    expect($problems)->toBe([]);
})->with('boost files');

it('gives the skill the YAML frontmatter Boost reads', function () {
    $skill = (string) file_get_contents(dirname(__DIR__, 2).'/resources/boost/skills/payrex-development/SKILL.md');

    expect(preg_match('/\A---\n(.*?)\n---\n/s', $skill, $matches))->toBe(1);

    $frontmatter = Yaml::parse($matches[1]);

    expect($frontmatter)->toBeArray()
        ->and($frontmatter['name'] ?? null)->toBe('payrex-development')
        ->and($frontmatter['description'] ?? null)->toBeString()->not->toBeEmpty();
});

it('renders the guidelines through Blade unchanged, apart from the verbatim directives', function () {
    $guidelines = (string) file_get_contents(dirname(__DIR__, 2).'/resources/boost/guidelines/core.blade.php');

    $rendered = html_entity_decode(Blade::render(str_replace('`', '___BACKTICK___', $guidelines)), ENT_QUOTES | ENT_HTML5);

    expect(str_replace('___BACKTICK___', '`', $rendered))
        ->toBe(preg_replace('/^@(?:end)?verbatim$/m', '', $guidelines));
});
