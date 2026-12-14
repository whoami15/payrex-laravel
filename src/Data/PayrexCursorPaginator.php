<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use ArrayAccess;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use stdClass;

/**
 * Adapts PayRex API responses to Laravel's CursorPaginator.
 *
 * @template-covariant T of PayrexObject
 *
 * @method $this appends(array<array-key, mixed>|string $key, string|null $value = null)
 * @method $this withQueryString()
 *
 * @extends CursorPaginator<int, T>
 */
final class PayrexCursorPaginator extends CursorPaginator // @phpstan-ignore generics.variance (covariant so a page of customers passes where a page of resources is expected; Laravel declares its value type invariant)
{
    /**
     * Create a new paginator over one page of a PayRex list.
     *
     * @param  array<int, T>|Collection<int, T>  $items
     * @param  array<string, mixed>  $options
     */
    public function __construct(
        mixed $items,
        int $perPage,
        protected bool $apiHasMore,
        ?Cursor $cursor = null,
        array $options = [],
    ) {
        $this->parameters = ['id'];

        parent::__construct($items, $perPage, $cursor, Arr::only($options, ['path', 'query', 'fragment', 'cursorName']));
    }

    /**
     * Determine if there are more items in the data store.
     *
     * An empty page has no item to derive a next cursor from, so it never reports more pages.
     */
    public function hasMorePages(): bool
    {
        return $this->items->isNotEmpty() && parent::hasMorePages();
    }

    /**
     * Get the cursor parameters for an item, always reading PayrexObject::$id as a string.
     *
     * @param  ArrayAccess<array-key, mixed>|stdClass  $item
     * @return array<string, mixed>
     */
    public function getParametersForItem($item): array
    {
        if ($item instanceof PayrexObject) {
            return ['id' => $item->id];
        }

        /** @var array<string, mixed> $parameters */
        $parameters = parent::getParametersForItem($item);

        return $parameters;
    }

    /**
     * Set the items for the paginator, using the API's has_more flag.
     *
     * A database cursor page for previous items arrives in reverse order and
     * Laravel flips it back. PayRex returns a `before` page in display order
     * already, so the items are kept as they are.
     */
    protected function setItems(mixed $items): void // @phpstan-ignore generics.variance, generics.variance (only the constructor calls it)
    {
        /** @var Collection<int, T> $collection the constructor receives the collection's list<T> */
        $collection = $items instanceof Collection ? $items : new Collection($items);

        $this->items = $collection->values();

        $this->hasMore = $this->items->isNotEmpty() && $this->apiHasMore;
    }
}
