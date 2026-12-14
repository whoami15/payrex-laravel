<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use ArrayAccess;
use BackedEnum;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use LogicException;

/**
 * @implements ArrayAccess<string, mixed>
 * @implements Arrayable<string, mixed>
 */
abstract readonly class DataObject implements Arrayable, ArrayAccess, JsonSerializable
{
    /**
     * Create a new data object instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        protected array $attributes,
    ) {}

    /**
     * Create a new instance from an array of API attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     */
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
        return $this->attributes[$offset] ?? null;
    }

    /**
     * Prevent setting values on the immutable object.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('PayRex data objects are immutable.');
    }

    /**
     * Prevent unsetting values on the immutable object.
     */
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

        if (! is_scalar($value)) {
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
        $value = $attributes[$key] ?? null;

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            $integer = (int) $value;

            return (float) $integer === $value ? $integer : null;
        }

        if (! is_string($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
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
        $value = $attributes[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, is_string(...)));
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

        if (! is_string($value)) {
            return null;
        }

        return $enumClass::tryFrom($value);
    }

    /**
     * Read a Unix timestamp attribute as a UTC date, treating zero as unset.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castTimestamp(array $attributes, string $key): ?CarbonImmutable
    {
        $timestamp = self::castInt($attributes, $key);

        if ($timestamp === null) {
            return null;
        }

        if ($timestamp <= 0) {
            return null;
        }

        return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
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

        return array_values(array_map(
            fn (array $member): DataObject => $class::from($member),
            array_filter($value, is_array(...)),
        ));
    }
}
