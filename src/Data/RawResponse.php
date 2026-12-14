<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Illuminate\Support\Arr;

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
     * Determine whether a key exists in the response body using dot notation.
     */
    public function has(string $key): bool
    {
        return Arr::has($this->attributes, $key);
    }

    /**
     * Read a value from the response body using dot notation.
     */
    public function get(string $key, mixed $default = null): mixed
    {
        return Arr::get($this->attributes, $key, $default);
    }

    /**
     * Hydrate the response as a resource, using the typed data object when the resource type is known.
     */
    public function toObject(): PayrexObject
    {
        if (($this->attributes['deleted'] ?? null) === true) {
            return DeletedResource::from($this->attributes);
        }

        return PayrexObject::constructFrom($this->attributes);
    }

    /**
     * Hydrate a list response as a collection, typing the items by the first item with a known resource type.
     *
     * @return PayrexCollection<PayrexObject>
     */
    public function toCollection(): PayrexCollection
    {
        $items = $this->attributes['data'] ?? null;
        $itemClass = PayrexObject::class;

        if (is_array($items)) {
            foreach ($items as $item) {
                if (! is_array($item) || ! PayrexObject::hasId($item)) {
                    continue;
                }

                $candidate = PayrexObject::classFor($item['resource'] ?? null);

                if ($candidate !== PayrexObject::class) {
                    $itemClass = $candidate;

                    break;
                }
            }
        }

        return new PayrexCollection($this->attributes, $itemClass);
    }
}
