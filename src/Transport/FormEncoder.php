<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\DataObject;
use Stringable;

/**
 * @internal
 */
final class FormEncoder
{
    /**
     * Normalize request parameters into plain values ready for encoding.
     *
     * An array whose keys are all integers becomes a list in its own order,
     * so an array that was filtered (`[3 => …, 7 => …]`) is still sent as a
     * list. Metadata keeps its keys, because PayRex stores numeric ones.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $params
     * @return array<TKey, mixed>
     */
    public static function normalize(array $params): array
    {
        return self::normalizeArray($params, keepKeys: false);
    }

    /**
     * Normalize one level of parameters, keeping its keys or turning integer keys into a list.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $params
     * @return array<TKey, mixed>
     */
    protected static function normalizeArray(array $params, bool $keepKeys): array
    {
        $normalized = [];

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $normalized[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->getTimestamp(),
                $value instanceof Stringable => (string) $value,
                $value instanceof DataObject => self::normalizeArray($value->toArray(), keepKeys: $key === 'metadata'),
                is_array($value) => self::normalizeArray($value, keepKeys: $key === 'metadata'),
                is_scalar($value) => $value,
                default => throw new InvalidArgumentException(sprintf(
                    'PayRex parameters must be scalars, enums, dates or arrays; %s given.',
                    get_debug_type($value),
                )),
            };
        }

        if ($keepKeys) {
            return $normalized;
        }

        if (! self::hasOnlyIntegerKeys($params)) {
            return $normalized;
        }

        return array_values($normalized);
    }

    /**
     * Determine if every key of the array is an integer, as in a list or a filtered list.
     *
     * @param  array<array-key, mixed>  $params
     */
    protected static function hasOnlyIntegerKeys(array $params): bool
    {
        foreach (array_keys($params) as $key) {
            if (! is_int($key)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Encode request parameters as an application/x-www-form-urlencoded body.
     *
     * @param  array<array-key, mixed>  $params
     */
    public static function encode(array $params): string
    {
        return self::encodeNormalized(self::normalize($params));
    }

    /**
     * Encode already-normalized parameters as an application/x-www-form-urlencoded body or query string.
     *
     * @param  array<array-key, mixed>  $params
     */
    public static function encodeNormalized(array $params): string
    {
        $pairs = [];

        self::flatten($params, null, $pairs);

        return implode('&', $pairs);
    }

    /**
     * @param  array<array-key, mixed>  $params
     * @param  list<string>  $pairs
     */
    protected static function flatten(array $params, ?string $prefix, array &$pairs): void
    {
        $isList = self::encodesAsList($prefix, $params);
        $previous = null;

        foreach ($params as $key => $value) {
            $name = match (true) {
                $prefix === null => (string) $key,
                $isList => "{$prefix}[]",
                default => "{$prefix}[{$key}]",
            };

            if (! is_array($value)) {
                $encodedName = urlencode($name);
                $encodedValue = urlencode(self::stringify($value));
                $pairs[] = "{$encodedName}={$encodedValue}";

                continue;
            }

            if ($isList) {
                $value = self::leadWithSharedKey($value, $previous);
                $previous = $value;
            }

            self::flatten($value, $name, $pairs);
        }
    }

    /**
     * Determine if a nested array is sent as a list with empty brackets.
     *
     * Metadata always keeps its keys: PayRex drops `metadata[]=value`.
     *
     * @param  array<array-key, mixed>  $params
     */
    protected static function encodesAsList(?string $prefix, array $params): bool
    {
        if ($prefix === null) {
            return false;
        }

        if ($prefix === 'metadata') {
            return false;
        }

        if (str_ends_with($prefix, '[metadata]')) {
            return false;
        }

        return array_is_list($params);
    }

    /**
     * Move the first scalar field that the previous list element also has to the front.
     *
     * PayRex starts a new list element when it sees a field name the current element
     * already holds, so an element must open with a field its predecessor has.
     *
     * @param  array<array-key, mixed>  $element
     * @param  array<array-key, mixed>|null  $previous
     * @return array<array-key, mixed>
     */
    protected static function leadWithSharedKey(array $element, ?array $previous): array
    {
        if ($previous === null) {
            return $element;
        }

        $fallbackArrayKey = null;

        foreach ($element as $key => $value) {
            if (! array_key_exists($key, $previous) || $previous[$key] === []) {
                continue;
            }

            if (! is_array($value)) {
                return [$key => $value] + $element;
            }

            if ($fallbackArrayKey === null && $value !== []) {
                $fallbackArrayKey = $key;
            }
        }

        if ($fallbackArrayKey !== null) {
            return [$fallbackArrayKey => $element[$fallbackArrayKey]] + $element;
        }

        return $element;
    }

    /**
     * Convert a scalar parameter value to the text a request sends for it.
     *
     * Public so RecordedRequest compares an expected value with the text
     * PayRex receives rather than with its PHP type.
     */
    public static function stringify(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value), $value instanceof Stringable => (string) $value,
            $value === null => '',
            default => throw new InvalidArgumentException(sprintf(
                'PayRex parameters must be scalars, enums, dates or arrays; %s given.',
                get_debug_type($value),
            )),
        };
    }
}
