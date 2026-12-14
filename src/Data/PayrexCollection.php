<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use ArrayAccess;
use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Traits\Dumpable;
use IteratorAggregate;
use JsonSerializable;
use LogicException;
use Traversable;

/**
 * @template-covariant T of PayrexObject
 *
 * @implements ArrayAccess<array-key, mixed>
 * @implements Arrayable<array-key, mixed>
 * @implements IteratorAggregate<int, T>
 */
final readonly class PayrexCollection implements Arrayable, ArrayAccess, Countable, IteratorAggregate, Jsonable, JsonSerializable
{
    use Dumpable;

    public ?string $resource;

    public bool $hasMore;

    /** @var list<T> */
    public array $data;

    /**
     * The body without its items, because the raw items would show the secret keys of webhook endpoints in a dump.
     *
     * @var array<array-key, mixed>
     */
    protected array $attributes;

    /**
     * Create a new collection from a PayRex list body.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<T>  $itemClass
     */
    public function __construct(
        array $attributes,
        protected string $itemClass,
    ) {
        $resource = $attributes['resource'] ?? null;
        $hasMore = $attributes['has_more'] ?? null;

        $this->resource = is_string($resource) ? $resource : null;
        $this->hasMore = $hasMore === true || $hasMore === 1;
        $this->data = $this->hydrateItems($attributes['data'] ?? null);
        $this->attributes = Arr::except($attributes, ['data']);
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
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName
     * @return PayrexCursorPaginator<T>
     */
    public function toCursorPaginator(int $perPage, ?Cursor $cursor, array $options): PayrexCursorPaginator
    {
        return new PayrexCursorPaginator(
            items: $this->data,
            perPage: $perPage,
            apiHasMore: $this->hasMore,
            cursor: $cursor,
            options: $options,
        );
    }

    public function isEmpty(): bool
    {
        return $this->data === [];
    }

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
     * Get the collection as a plain array, delegating item serialization to each data object.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return [
            ...$this->attributes,
            'data' => array_map(
                static fn (PayrexObject $item): array => $item->toArray(),
                $this->data,
            ),
        ];
    }

    /**
     * Get the JSON-serializable representation of the collection, delegating item serialization to each data object.
     *
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Convert the collection to its JSON representation.
     *
     * @param  int  $options
     */
    public function toJson($options = 0): string
    {
        return json_encode($this->jsonSerialize(), $options | JSON_THROW_ON_ERROR);
    }

    public function offsetExists(mixed $offset): bool
    {
        if ($offset === 'data') {
            return true;
        }

        return isset($this->attributes[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        if ($offset === 'data') {
            return $this->data;
        }

        return $this->attributes[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('PayrexCollection is immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('PayrexCollection is immutable.');
    }
}
