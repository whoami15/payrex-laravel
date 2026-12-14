<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;

it('maps items to typed DTO instances', function () {
    $collection = new PayrexCollection(
        [
            'resource' => 'list',
            'has_more' => false,
            'data' => [
                ['id' => 'obj_1', 'resource' => 'test'],
                ['id' => 'obj_2', 'resource' => 'test'],
            ],
        ],
        PayrexObject::class,
    );

    expect($collection->resource)->toBe('list')
        ->and($collection->hasMore)->toBeFalse()
        ->and($collection->data)->toHaveCount(2)
        ->and($collection->data[0])->toBeInstanceOf(PayrexObject::class)
        ->and($collection->data[0]->id)->toBe('obj_1')
        ->and($collection->data[1]->id)->toBe('obj_2');
});

it('is countable', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => [['id' => 'obj_1', 'resource' => 'test'], ['id' => 'obj_2', 'resource' => 'test']]],
        PayrexObject::class,
    );

    expect(count($collection))->toBe(2);
});

it('is iterable', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => [['id' => 'obj_1', 'resource' => 'test'], ['id' => 'obj_2', 'resource' => 'test']]],
        PayrexObject::class,
    );

    $ids = [];
    foreach ($collection as $item) {
        $ids[] = $item->id;
    }

    expect($ids)->toBe(['obj_1', 'obj_2']);
});

it('gives the keys of the list by array access', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => [['id' => 'obj_1', 'resource' => 'test']]],
        PayrexObject::class,
    );

    expect(isset($collection['resource']))->toBeTrue()
        ->and(isset($collection['nonexistent']))->toBeFalse()
        ->and($collection['resource'])->toBe('list')
        ->and($collection['has_more'])->toBeFalse()
        ->and($collection['data'])->toHaveCount(1)
        ->and($collection['data'][0])->toBeInstanceOf(PayrexObject::class)
        ->and($collection['data'][0]->id)->toBe('obj_1');
});

it('throws LogicException on ArrayAccess mutation', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => []],
        PayrexObject::class,
    );

    $collection['resource'] = 'changed';
})->throws(LogicException::class, 'PayrexCollection is immutable.');

it('throws LogicException on ArrayAccess unset', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => []],
        PayrexObject::class,
    );

    unset($collection['resource']);
})->throws(LogicException::class, 'PayrexCollection is immutable.');

it('handles empty collection', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => []],
        PayrexObject::class,
    );

    expect(count($collection))->toBe(0)
        ->and($collection->data)->toBe([]);
});

it('serializes to JSON', function () {
    $attributes = ['resource' => 'list', 'has_more' => false, 'data' => [['id' => 'obj_1', 'resource' => 'test']]];
    $collection = new PayrexCollection($attributes, PayrexObject::class);

    expect(json_encode($collection))->toBe(json_encode($attributes));
});

it('toCursorPaginator returns a PayrexCursorPaginator', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => true, 'data' => [
            ['id' => 'obj_1', 'resource' => 'test'],
            ['id' => 'obj_2', 'resource' => 'test'],
        ]],
        PayrexObject::class,
    );

    $paginator = $collection->toCursorPaginator(perPage: 10);

    expect($paginator)->toBeInstanceOf(PayrexCursorPaginator::class)
        ->and($paginator->items())->toHaveCount(2)
        ->and($paginator->perPage())->toBe(10)
        ->and($paginator->hasMorePages())->toBeTrue();
});

it('toCursorPaginator defaults perPage to current page size', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => [
            ['id' => 'obj_1', 'resource' => 'test'],
            ['id' => 'obj_2', 'resource' => 'test'],
            ['id' => 'obj_3', 'resource' => 'test'],
        ]],
        PayrexObject::class,
    );

    $paginator = $collection->toCursorPaginator();

    expect($paginator->perPage())->toBe(3)
        ->and($paginator->hasMorePages())->toBeFalse();
});

it('toCursorPaginator forwards hasMore false correctly', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => [
            ['id' => 'obj_1', 'resource' => 'test'],
        ]],
        PayrexObject::class,
    );

    $paginator = $collection->toCursorPaginator();

    expect($paginator->hasMorePages())->toBeFalse()
        ->and($paginator->nextCursor())->toBeNull();
});

it('toCursorPaginator works with empty collection', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => []],
        PayrexObject::class,
    );

    $paginator = $collection->toCursorPaginator(perPage: 10);

    expect($paginator->items())->toHaveCount(0)
        ->and($paginator->hasMorePages())->toBeFalse();
});

it('toCursorPaginator defaults perPage to 1 on empty collection', function () {
    $collection = new PayrexCollection(
        ['resource' => 'list', 'has_more' => false, 'data' => []],
        PayrexObject::class,
    );

    $paginator = $collection->toCursorPaginator();

    expect($paginator->perPage())->toBe(1)
        ->and($paginator->items())->toHaveCount(0);
});

it('hydrates when list fields have unexpected types', function () {
    $collection = new PayrexCollection(['resource' => ['list'], 'has_more' => 'yes', 'data' => 'nope'], PayrexObject::class);

    expect($collection->resource)->toBeNull()
        ->and($collection->hasMore)->toBeFalse()
        ->and($collection->data)->toBe([]);
});

it('skips list items that are not resources', function () {
    $collection = new PayrexCollection(['data' => [['id' => 'obj_1'], 'not-an-array', ['name' => 'no id'], ['id' => '']]], PayrexObject::class);

    expect($collection->data)->toHaveCount(1)
        ->and($collection->data[0]->id)->toBe('obj_1');
});

it('skips and keeps list items by the same id rule as a single resource', function () {
    $collection = new PayrexCollection(['data' => [['id' => false], ['id' => 42], ['id' => ['nested']]]], PayrexObject::class);

    expect($collection->data)->toHaveCount(1)
        ->and($collection->data[0]->id)->toBe('42')
        ->and(PayrexObject::from(['id' => 42])->id)->toBe('42');
});

it('returns the first and last items of the page', function () {
    $collection = new PayrexCollection(
        ['data' => [['id' => 'obj_1'], ['id' => 'obj_2'], ['id' => 'obj_3']]],
        PayrexObject::class,
    );

    expect($collection->first()?->id)->toBe('obj_1')
        ->and($collection->last()?->id)->toBe('obj_3');
});

it('returns null for the first and last items of an empty page', function () {
    $collection = new PayrexCollection(['data' => []], PayrexObject::class);

    expect($collection->first())->toBeNull()
        ->and($collection->last())->toBeNull();
});

it('returns the items of the page as a Laravel collection', function () {
    $collection = new PayrexCollection([
        'resource' => 'list',
        'has_more' => false,
        'data' => [
            ['id' => 'cus_1', 'resource' => 'customer', 'email' => 'ana@example.com'],
            ['id' => 'cus_2', 'resource' => 'customer', 'email' => 'ben@example.com'],
        ],
    ], Customer::class);

    $items = $collection->collect();

    expect($items)->toBeInstanceOf(Collection::class)
        ->and($items->map(fn (Customer $customer) => $customer->email)->all())->toBe(['ana@example.com', 'ben@example.com'])
        ->and($items->push(Customer::from(['id' => 'cus_3'])))->toHaveCount(3)
        ->and($collection)->toHaveCount(2);
});

it('says whether the page has any items', function () {
    $empty = new PayrexCollection(['data' => [], 'has_more' => true], PayrexObject::class);
    $filled = new PayrexCollection(['data' => [['id' => 'obj_1']]], PayrexObject::class);

    expect($empty->isEmpty())->toBeTrue()
        ->and($empty->isNotEmpty())->toBeFalse()
        ->and($filled->isEmpty())->toBeFalse()
        ->and($filled->isNotEmpty())->toBeTrue();
});

it('delegates item JSON serialization so webhook signing secrets stay redacted in lists', function () {
    $collection = new PayrexCollection([
        'resource' => 'list',
        'has_more' => false,
        'data' => [loadFixture('webhook/created.json')],
    ], WebhookEndpoint::class);

    expect(json_encode($collection))->not->toContain('whsk_xxxxx')
        ->and($collection->first()?->secretKey())->toBe('whsk_xxxxx');

    $empty = new PayrexCollection([], Customer::class);
    expect(isset($empty['data']))->toBeTrue();
});

it('reads has_more as a boolean or as 1 and 0', function (mixed $value, bool $expected) {
    $collection = new PayrexCollection(['resource' => 'list', 'has_more' => $value, 'data' => []], PayrexObject::class);

    expect($collection->hasMore)->toBe($expected);
})->with([
    [true, true],
    [1, true],
    [false, false],
    [0, false],
    ['yes', false],
    [null, false],
]);
