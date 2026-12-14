<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class RawResponse extends DataObject
{
    /**
     * Create a new instance from the decoded response body.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new self($attributes);
    }

    /**
     * Hydrate the response as a resource, using the typed data object when the resource type is known.
     */
    public function toObject(): PayrexObject
    {
        return PayrexObject::constructFrom($this->attributes);
    }

    /**
     * Hydrate a list response as a collection, typing the items by the resource of the first one.
     *
     * @return PayrexCollection<PayrexObject>
     */
    public function toCollection(): PayrexCollection
    {
        $items = $this->attributes['data'] ?? null;
        $firstItem = is_array($items) ? reset($items) : null;
        $resource = is_array($firstItem) ? ($firstItem['resource'] ?? null) : null;

        return new PayrexCollection($this->attributes, PayrexObject::classFor($resource));
    }
}
