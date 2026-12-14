<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use ArrayAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use Illuminate\Support\Traits\Dumpable;
use JsonSerializable;
use LegionHQ\LaravelPayrex\Support\Integer;
use LegionHQ\LaravelPayrex\Support\Timestamp;
use LogicException;

/**
 * @implements ArrayAccess<array-key, mixed>
 * @implements Arrayable<array-key, mixed>
 */
abstract readonly class DataObject implements Arrayable, ArrayAccess, Jsonable, JsonSerializable
{
    use Dumpable;

    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        protected array $attributes,
    ) {}

    /** @param  array<array-key, mixed>  $attributes */
    abstract public static function from(array $attributes): static;

    /**
     * Get the object as a plain array.
     *
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->attributes;
    }

    /**
     * Get the JSON-serializable representation of the object.
     *
     * @return array<array-key, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * Convert the object to its JSON representation.
     *
     * @param  int  $options
     */
    public function toJson($options = 0): string
    {
        return json_encode($this->jsonSerialize(), $options | JSON_THROW_ON_ERROR);
    }

    public function offsetExists(mixed $offset): bool
    {
        return isset($this->attributes[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->attributes[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('PayRex data objects are immutable.');
    }

    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('PayRex data objects are immutable.');
    }

    /**
     * Read an attribute as a string when it holds a scalar.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castString(array $attributes, string $key): ?string
    {
        $value = $attributes[$key] ?? null;

        if (is_bool($value) || ! is_scalar($value)) {
            return null;
        }

        return (string) $value;
    }

    /**
     * Read an attribute as an integer, accepting whole floats and numeric strings.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castInt(array $attributes, string $key): ?int
    {
        return Integer::parse($attributes[$key] ?? null);
    }

    /**
     * Read an attribute as a boolean when it holds a real boolean.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castBool(array $attributes, string $key): ?bool
    {
        $value = $attributes[$key] ?? null;

        return is_bool($value) ? $value : null;
    }

    /**
     * Read an attribute as a list of its string members.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return list<string>
     */
    protected static function castStrings(array $attributes, string $key): array
    {
        return array_values(array_filter(self::castArray($attributes, $key), is_string(...)));
    }

    /**
     * Read an attribute as a list of its integer members.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return list<int>
     */
    protected static function castInts(array $attributes, string $key): array
    {
        return array_values(array_filter(array_map(Integer::parse(...), self::castArray($attributes, $key)), is_int(...)));
    }

    /**
     * Map a list of string values into known cases of a string-backed enum, skipping unknown values.
     *
     * @template TEnum of BackedEnum
     *
     * @param  list<string>  $values
     * @param  class-string<TEnum>  $enumClass
     * @return list<TEnum>
     */
    protected static function mapEnums(array $values, string $enumClass): array
    {
        return array_values(array_filter(array_map(static fn (string $value): ?BackedEnum => $enumClass::tryFrom($value), $values)));
    }

    /**
     * Read an attribute as an array, defaulting to an empty one.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<array-key, mixed>
     */
    protected static function castArray(array $attributes, string $key): array
    {
        $value = $attributes[$key] ?? null;

        return is_array($value) ? $value : [];
    }

    /**
     * Read an attribute as a string-backed enum case, ignoring unknown values.
     *
     * @template TEnum of BackedEnum
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<TEnum>  $enumClass
     * @return TEnum|null
     */
    protected static function castEnum(array $attributes, string $key, string $enumClass): ?BackedEnum
    {
        $value = $attributes[$key] ?? null;

        if ($value instanceof $enumClass) {
            return $value;
        }

        if (! is_string($value)) {
            return null;
        }

        return $enumClass::tryFrom($value);
    }

    /**
     * Read a Unix timestamp attribute as a UTC date, treating zero and non-positive values as unset.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castTimestamp(array $attributes, string $key): ?CarbonImmutable
    {
        return Timestamp::parse($attributes[$key] ?? null);
    }

    /**
     * Read a nested attribute as a data object.
     *
     * @template TObject of DataObject
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<TObject>  $class
     * @return TObject|null
     */
    protected static function castObject(array $attributes, string $key, string $class): ?DataObject
    {
        $value = $attributes[$key] ?? null;

        if (! is_array($value)) {
            return null;
        }

        if ($value === []) {
            return null;
        }

        return $class::from($value);
    }

    /**
     * Read a nested attribute as a list of data objects, skipping members that are not arrays.
     *
     * @template TObject of DataObject
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<TObject>  $class
     * @return list<TObject>
     */
    protected static function castList(array $attributes, string $key, string $class): array
    {
        $value = $attributes[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $index => $member) {
            if (is_int($index) && is_array($member)) {
                $items[] = $class::from($member);
            }
        }

        return $items;
    }
}
