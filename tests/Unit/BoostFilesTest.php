<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Str;
use Symfony\Component\Yaml\Yaml;

it('names only package classes and namespaces that exist', function () {
    $documents = implode("\n", array_map(fn (string $path): string => (string) file_get_contents(dirname(__DIR__, 2).'/'.$path), documentPaths()));

    preg_match_all('/LegionHQ\\\\LaravelPayrex\\\\[\w\\\\]+/', $documents, $matches);
    $classes = packageClasses();

    $missing = array_filter(
        array_unique($matches[0]),
        fn (string $name): bool => ! in_array($name, $classes, true)
            && array_filter($classes, fn (string $class): bool => str_starts_with($class, "{$name}\\")) === [],
    );

    expect($matches[0])->not->toBeEmpty()
        ->and($missing)->toBe([]);
});

it('names, in code and between backticks, only classes that exist or that the files import', function (string $path) {
    $text = file_get_contents(dirname(__DIR__, 2).'/'.$path);
    $code = '';

    preg_match_all('/```.*?```|`[^`\n]+`/s', $text, $spans);
    preg_match_all('/^use ([\w\\\\]+);$/m', $text, $imports);

    foreach ($spans[0] as $span) {
        $code .= preg_replace(['~//[^\n]*~', '/\'[^\'\n]*\'|"[^"\n]*"/', '/\w+(?:\\\\\w+)+/'], '', $span)."\n";
    }

    preg_match_all('/(?<![\w$>:\\\\-])[A-Z][a-z][A-Za-z0-9]*(?![\w-])/', $code, $names);
    preg_match_all('/\bclass (\w+)/', $code, $declared);

    $known = [
        ...array_map(class_basename(...), packageClasses()),
        ...array_map(class_basename(...), $imports[1]),
        ...$declared[1],
        'Authenticatable', 'Context', 'Http', 'Number', 'Order', 'PreventRequestForgery', 'Request', 'ShouldQueue', 'User', 'ValidateCsrfToken',
    ];

    expect($names[0])->not->toBeEmpty()
        ->and(array_values(array_unique(array_diff($names[0], $known))))->toBe([]);
})->with(documentPaths());

it('lists every reference file of the skill in SKILL.md', function () {
    $skill = dirname(__DIR__, 2).'/resources/boost/skills/payrex-development';

    preg_match_all('/^- `(references\/[\w-]+\.md)`/m', (string) file_get_contents("{$skill}/SKILL.md"), $listed);

    $files = array_map(fn (string $path): string => Str::after($path, "{$skill}/"), glob("{$skill}/references/*.md") ?: []);

    expect($files)->not->toBeEmpty()
        ->and($listed[1])->toEqualCanonicalizing($files);
});

it('gives the skill the YAML frontmatter Boost reads', function () {
    $skill = (string) file_get_contents(dirname(__DIR__, 2).'/resources/boost/skills/payrex-development/SKILL.md');

    expect(preg_match('/\A---\n(.*?)\n---\n/s', $skill, $matches))->toBe(1);

    $frontmatter = Yaml::parse($matches[1]);

    expect($frontmatter)->toBeArray()
        ->and($frontmatter['name'] ?? null)->toBe('payrex-development')
        ->and($frontmatter['description'] ?? null)->toBeString()->not->toBeEmpty();
});

it('renders the guideline through Blade unchanged', function () {
    $guideline = (string) file_get_contents(dirname(__DIR__, 2).'/resources/boost/guidelines/core.blade.php');

    expect(Blade::render($guideline))->toBe($guideline);
});
