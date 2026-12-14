<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;

final readonly class DataObjectProbe extends DataObject
{
    public function __construct(
        array $attributes,
        public ?string $name = null,
        public ?int $count = null,
        public ?bool $active = null,
        public array $tags = [],
        public array $options = [],
        public ?CaptureType $capture = null,
        public ?CarbonImmutable $at = null,
        public ?DataObjectProbe $child = null,
        public array $children = [],
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            name: self::castString($attributes, 'name'),
            count: self::castInt($attributes, 'count'),
            active: self::castBool($attributes, 'active'),
            tags: self::castStrings($attributes, 'tags'),
            options: self::castArray($attributes, 'options'),
            capture: self::castEnum($attributes, 'capture', CaptureType::class),
            at: self::castTimestamp($attributes, 'at'),
            child: self::castObject($attributes, 'child', self::class),
            children: self::castList($attributes, 'children', self::class),
        );
    }
}

it('casts integers from integers, whole floats and numeric strings', function (mixed $input, ?int $expected) {
    expect(DataObjectProbe::from(['count' => $input])->count)->toBe($expected);
})->with([
    [10000, 10000],
    ['10000', 10000],
    [10000.0, 10000],
    ['12.5', null],
    [12.5, null],
    [1e20, null],
    [-1e20, null],
    [INF, null],
    [-INF, null],
    [NAN, null],
    [(float) PHP_INT_MAX, null],
    [(float) PHP_INT_MIN, PHP_INT_MIN],
    ['abc', null],
    [true, null],
    [[], null],
    [null, null],
]);

it('casts strings from scalars only', function (mixed $input, ?string $expected) {
    expect(DataObjectProbe::from(['name' => $input])->name)->toBe($expected);
})->with([
    ['abc', 'abc'],
    [123, '123'],
    [['x'], null],
    [null, null],
]);

it('casts timestamps to UTC and treats zero as unset', function () {
    $probe = DataObjectProbe::from(['at' => 1794549248]);

    expect($probe->at)->toBeInstanceOf(CarbonImmutable::class)
        ->and($probe->at->getTimestamp())->toBe(1794549248)
        ->and($probe->at->getTimezone()->getName())->toBe('UTC')
        ->and(DataObjectProbe::from(['at' => '1794549248'])->at?->getTimestamp())->toBe(1794549248)
        ->and(DataObjectProbe::from(['at' => 0])->at)->toBeNull()
        ->and(DataObjectProbe::from(['at' => null])->at)->toBeNull()
        ->and(DataObjectProbe::from([])->at)->toBeNull();
});

it('casts enums and returns null for unknown or mistyped values', function () {
    expect(DataObjectProbe::from(['capture' => 'manual'])->capture)->toBe(CaptureType::Manual)
        ->and(DataObjectProbe::from(['capture' => 'nope'])->capture)->toBeNull()
        ->and(DataObjectProbe::from(['capture' => ['manual']])->capture)->toBeNull()
        ->and(DataObjectProbe::from(['capture' => 5])->capture)->toBeNull()
        ->and(DataObjectProbe::from([])->capture)->toBeNull();
});

it('returns empty arrays instead of null for lists and maps', function () {
    $probe = DataObjectProbe::from(['tags' => null, 'options' => 'nope']);

    expect($probe->tags)->toBe([])
        ->and($probe->options)->toBe([])
        ->and($probe->children)->toBe([])
        ->and(DataObjectProbe::from(['tags' => ['card', 5, null, 'gcash']])->tags)->toBe(['card', 'gcash'])
        ->and(DataObjectProbe::from(['options' => ['a' => 'b']])->options)->toBe(['a' => 'b']);
});

it('casts booleans from real booleans only', function () {
    expect(DataObjectProbe::from(['active' => false])->active)->toBeFalse()
        ->and(DataObjectProbe::from(['active' => 'true'])->active)->toBeNull();
});

it('casts nested objects and lists of objects', function () {
    $probe = DataObjectProbe::from([
        'child' => ['name' => 'inner'],
        'children' => [['name' => 'one'], 'not-an-array', ['name' => 'two']],
    ]);

    expect($probe->child?->name)->toBe('inner')
        ->and(array_map(fn (DataObjectProbe $child) => $child->name, $probe->children))->toBe(['one', 'two'])
        ->and(DataObjectProbe::from(['child' => []])->child)->toBeNull()
        ->and(DataObjectProbe::from(['child' => 'id_only'])->child)->toBeNull();
});

it('exposes the raw attributes through array access, toArray and JSON', function () {
    $probe = DataObjectProbe::from(['name' => 'abc', 'count' => '5']);

    expect($probe['count'])->toBe('5')
        ->and(isset($probe['name']))->toBeTrue()
        ->and(isset($probe['missing']))->toBeFalse()
        ->and($probe['missing'])->toBeNull()
        ->and($probe->toArray())->toBe(['name' => 'abc', 'count' => '5'])
        ->and(json_encode($probe))->toBe('{"name":"abc","count":"5"}');
});

it('is immutable through array access', function () {
    $probe = DataObjectProbe::from(['name' => 'abc']);

    expect(fn () => $probe['name'] = 'changed')->toThrow(LogicException::class, 'PayRex data objects are immutable.')
        ->and(function () use ($probe) {
            unset($probe['name']);
        })->toThrow(LogicException::class, 'PayRex data objects are immutable.');
});

it('keeps an enum case it is given', function () {
    expect(PaymentIntent::from(['id' => 'pi_1', 'status' => PaymentIntentStatus::Succeeded])->status)->toBe(PaymentIntentStatus::Succeeded);
});

it('leaves a timestamp empty when it is too large for a date', function () {
    expect(PaymentIntent::from(['id' => 'pi_1', 'created_at' => PHP_INT_MAX])->createdAt)->toBeNull();
});
