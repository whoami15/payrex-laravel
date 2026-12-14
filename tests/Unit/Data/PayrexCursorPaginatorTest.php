<?php

declare(strict_types=1);

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Pagination\Cursor;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Facades\Payrex;

it('uses the API has_more flag instead of item count', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
        PayrexObject::from(['id' => 'obj_2']),
    ];

    $paginator = new PayrexCursorPaginator($items, 2, apiHasMore: true);

    expect($paginator->hasMorePages())->toBeTrue()
        ->and($paginator->items())->toHaveCount(2);
});

it('reports no more pages when API says has_more is false', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 10, apiHasMore: false);

    expect($paginator->hasMorePages())->toBeFalse();
});

it('generates next cursor from the last item id', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
        PayrexObject::from(['id' => 'obj_2']),
        PayrexObject::from(['id' => 'obj_3']),
    ];

    $paginator = new PayrexCursorPaginator($items, 3, apiHasMore: true);

    $nextCursor = $paginator->nextCursor();

    expect($nextCursor)->not->toBeNull()
        ->and($nextCursor->parameter('id'))->toBe('obj_3')
        ->and($nextCursor->pointsToNextItems())->toBeTrue();
});

it('returns null next cursor when no more pages', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 10, apiHasMore: false);

    expect($paginator->nextCursor())->toBeNull();
});

it('generates previous cursor from the first item id when navigating forward', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_4']),
        PayrexObject::from(['id' => 'obj_5']),
    ];

    $cursor = new Cursor(['id' => 'obj_3'], pointsToNextItems: true);
    $paginator = new PayrexCursorPaginator($items, 2, apiHasMore: true, cursor: $cursor);

    $prevCursor = $paginator->previousCursor();

    expect($prevCursor)->not->toBeNull()
        ->and($prevCursor->parameter('id'))->toBe('obj_4')
        ->and($prevCursor->pointsToPreviousItems())->toBeTrue();
});

it('returns null previous cursor on the first page', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 10, apiHasMore: false);

    expect($paginator->previousCursor())->toBeNull();
});

it('serializes to the expected array structure', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
        PayrexObject::from(['id' => 'obj_2']),
    ];

    $paginator = new PayrexCursorPaginator($items, 2, apiHasMore: true);
    $array = $paginator->toArray();

    expect($array)->toHaveKeys(['data', 'path', 'per_page', 'next_cursor', 'next_page_url', 'prev_cursor', 'prev_page_url'])
        ->and($array['per_page'])->toBe(2)
        ->and($array['next_cursor'])->not->toBeNull()
        ->and($array['prev_cursor'])->toBeNull();
});

it('has no more pages after an empty page', function (bool $apiHasMore, ?Cursor $cursor) {
    $paginator = new PayrexCursorPaginator([], 10, $apiHasMore, $cursor);

    expect($paginator->items())->toBe([])
        ->and($paginator->hasMorePages())->toBeFalse()
        ->and($paginator->nextCursor())->toBeNull();
})->with([
    'empty list' => [false, null],
    'has_more without items' => [true, null],
    'before the first item' => [false, new Cursor(['id' => 'obj_1'], pointsToNextItems: false)],
]);

it('keeps has_more and the cursor parameter whatever the options say', function () {
    $paginator = new PayrexCursorPaginator([PayrexObject::from(['id' => 'obj_1'])], 1, apiHasMore: true, options: ['apiHasMore' => false, 'parameters' => ['name']]);

    expect($paginator->nextCursor()?->parameter('id'))->toBe('obj_1');
});

it('does not slice items like the base CursorPaginator', function () {
    // Base CursorPaginator fetches perPage+1 items and slices. Ours should keep all items.
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
        PayrexObject::from(['id' => 'obj_2']),
        PayrexObject::from(['id' => 'obj_3']),
    ];

    $paginator = new PayrexCursorPaginator($items, 3, apiHasMore: true);

    expect($paginator->items())->toHaveCount(3);
});

it('appends query parameters to pagination URLs', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 1, apiHasMore: true, options: ['path' => '/customers']);
    $paginator->appends(['limit' => 5, 'name' => 'Juan']);

    $nextUrl = $paginator->nextPageUrl();

    expect($nextUrl)->toContain('/customers')
        ->and($nextUrl)->toContain('limit=5')
        ->and($nextUrl)->toContain('name=Juan')
        ->and($nextUrl)->toContain('cursor=');
});

it('defaults path to root when no path option provided', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 1, apiHasMore: true);

    expect($paginator->path())->toBe('/');
});

it('accepts a custom path via options', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
    ];

    $paginator = new PayrexCursorPaginator($items, 1, apiHasMore: true, options: ['path' => '/api/customers']);

    expect($paginator->path())->toBe('/api/customers');
});

it('keeps a previous page in the order PayRex returns it', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_2']),
        PayrexObject::from(['id' => 'obj_3']),
    ];

    $cursor = new Cursor(['id' => 'obj_4'], pointsToNextItems: false);
    $paginator = new PayrexCursorPaginator($items, 2, apiHasMore: true, cursor: $cursor);

    $ids = collect($paginator->items())->map(fn ($item) => $item->id)->all();

    expect($ids)->toBe(['obj_2', 'obj_3'])
        ->and($paginator->previousCursor()->parameter('id'))->toBe('obj_2')
        ->and($paginator->previousCursor()->pointsToPreviousItems())->toBeTrue()
        ->and($paginator->nextCursor()->parameter('id'))->toBe('obj_3')
        ->and($paginator->nextCursor()->pointsToNextItems())->toBeTrue();
});

it('has no previous cursor when a previous page is the first page', function () {
    $items = [
        PayrexObject::from(['id' => 'obj_1']),
        PayrexObject::from(['id' => 'obj_2']),
    ];

    $cursor = new Cursor(['id' => 'obj_3'], pointsToNextItems: false);
    $paginator = new PayrexCursorPaginator($items, 2, apiHasMore: false, cursor: $cursor);

    expect($paginator->previousCursor())->toBeNull()
        ->and($paginator->nextCursor()->parameter('id'))->toBe('obj_2');
});

it('links to the next page after through() turns the items into arrays', function () {
    Payrex::fake(['GET customers' => ['has_more' => true, 'data' => [['id' => 'cus_1', 'name' => 'Ana'], ['id' => 'cus_2', 'name' => 'Ben']]]]);

    $paginator = Payrex::customers()->paginate(2)
        ->through(fn (Customer $customer): array => ['id' => $customer->id, 'name' => $customer->name]);

    expect($paginator->items())->toBe([['id' => 'cus_1', 'name' => 'Ana'], ['id' => 'cus_2', 'name' => 'Ben']])
        ->and($paginator->nextCursor()?->parameter('id'))->toBe('cus_2');
});

it('links to the next page after the items are wrapped in API resources', function () {
    Payrex::fake(['GET customers' => ['has_more' => true, 'data' => [['id' => 'cus_1'], ['id' => 'cus_2']]]]);

    $collection = JsonResource::collection(Payrex::customers()->paginate(2));

    expect($collection->resource->nextCursor()?->parameter('id'))->toBe('cus_2');
});
