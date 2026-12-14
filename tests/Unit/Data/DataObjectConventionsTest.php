<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\PayrexObject;

function dataObjectClasses(): array
{
    return collect(glob(__DIR__.'/../../../src/Data/*.php'))
        ->map(fn (string $path) => 'LegionHQ\\LaravelPayrex\\Data\\'.basename($path, '.php'))
        ->filter(fn (string $class) => is_subclass_of($class, DataObject::class))
        ->values()
        ->all();
}

it('exposes no union-typed properties', function () {
    $offenders = [];

    foreach (dataObjectClasses() as $class) {
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getType() instanceof ReflectionUnionType) {
                $offenders[] = "{$class}::\${$property->getName()}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('never makes an array property nullable', function () {
    $offenders = [];

    foreach (dataObjectClasses() as $class) {
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();

            if (! $type instanceof ReflectionNamedType) {
                continue;
            }

            if ($type->getName() !== 'array') {
                continue;
            }

            if ($type->allowsNull()) {
                $offenders[] = "{$class}::\${$property->getName()}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('no longer has expandRelation', function () {
    expect(method_exists(PayrexObject::class, 'expandRelation'))->toBeFalse();
});
