<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Collection;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;

/**
 * @template-covariant T of PayrexObject
 *
 * @implements ArrayAccess<string, mixed>
 * @implements IteratorAggregate<int, T>
 */
final readonly class PayrexCollection implements ArrayAccess, Countable, IteratorAggregate, JsonSerializable
{
    public ?string $resource;

    public bool $hasMore;

    /** @var array<int, T> */
    public array $data;

    /**
     * Create a new collection from a PayRex list body.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<T>  $itemClass
     */
    public function __construct(
        protected array $attributes,
        protected string $itemClass,
    ) {
        $resource = $attributes['resource'] ?? null;
        $hasMore = $attributes['has_more'] ?? null;

        $this->resource = is_string($resource) ? $resource : null;
        $this->hasMore = $hasMore === true;
        $this->data = $this->hydrateItems($attributes['data'] ?? null);
    }

    /**
     * Hydrate the list items, skipping members that are not resources with an ID.
     *
     * @return list<T>
     */
    protected function hydrateItems(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $hydrated = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            if (! PayrexObject::hasId($item)) {
                continue;
            }

            $hydrated[] = ($this->itemClass)::from($item);
        }

        return $hydrated;
    }

    /**
     * Convert the collection to a Laravel CursorPaginator.
     *
     * @internal
     *
     * @param  int|null  $perPage  Items per page (defaults to the current page size, minimum 1).
     * @param  Cursor|null  $cursor  Current cursor for previous/next page determination.
     * @param  array<string, mixed>  $options  Additional paginator options (path, query, fragment, pageName).
     * @return PayrexCursorPaginator<T>
     */
    public function toCursorPaginator(?int $perPage = null, ?Cursor $cursor = null, array $options = []): PayrexCursorPaginator
    {
        return new PayrexCursorPaginator(
            items: $this->data,
            perPage: $perPage ?? max($this->count(), 1),
            apiHasMore: $this->hasMore,
            cursor: $cursor,
            options: $options,
        );
    }

    /**
     * Determine if the current page has no items.
     */
    public function isEmpty(): bool
    {
        return $this->data === [];
    }

    /**
     * Determine if the current page has at least one item.
     */
    public function isNotEmpty(): bool
    {
        return ! $this->isEmpty();
    }

    /**
     * Get the first item of the current page, or null when the page is empty.
     *
     * @return T|null
     */
    public function first(): ?PayrexObject
    {
        return $this->data[0] ?? null;
    }

    /**
     * Get the last item of the current page, or null when the page is empty.
     *
     * Its ID is the `after` cursor for the next page.
     *
     * @return T|null
     */
    public function last(): ?PayrexObject
    {
        return $this->data === [] ? null : $this->data[array_key_last($this->data)];
    }

    /**
     * Get the items of the current page as a Laravel collection.
     *
     * @return Collection<int, T>
     */
    public function collect(): Collection // @phpstan-ignore generics.variance (a new collection each call; changing it cannot reach this page)
    {
        return new Collection($this->data);
    }

    /**
     * Get the number of items in the current page.
     */
    public function count(): int
    {
        return count($this->data);
    }

    /**
     * Get an iterator for the items in the current page.
     *
     * @return Traversable<int, T>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->data);
    }

    /**
     * Get the JSON-serializable representation of the collection.
     *
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->attributes;
    }

    /**
     * Determine if the given offset exists.
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    /**
     * Get the value at the given offset.
     */
    public function offsetGet(mixed $offset): mixed
    {
        if ($offset === 'data') {
            return $this->data;
        }

        return $this->attributes[$offset] ?? null;
    }

    /**
     * Prevent setting values on the immutable collection.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('PayrexCollection is immutable.');
    }

    /**
     * Prevent unsetting values on the immutable collection.
     */
    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('PayrexCollection is immutable.');
    }
}
