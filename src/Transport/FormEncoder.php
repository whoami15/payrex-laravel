<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use BackedEnum;
use DateTimeInterface;
use InvalidArgumentException;
use Stringable;

/**
 * @internal
 */
final class FormEncoder
{
    /**
     * Normalize request parameters into plain values ready for encoding.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $params
     * @return array<TKey, mixed>
     */
    public static function normalize(array $params): array
    {
        $normalized = [];

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $normalized[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->getTimestamp(),
                is_array($value) => self::normalize($value),
                default => $value,
            };
        }

        if (array_is_list($params)) {
            return array_values($normalized);
        }

        return $normalized;
    }

    /**
     * Replace booleans with the "true" and "false" text a form body sends, for use in a query string.
     *
     * Left alone, a query string would carry them as "1" and "0".
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $params
     * @return array<TKey, mixed>
     */
    public static function booleansAsText(array $params): array
    {
        return array_map(fn (mixed $value): mixed => match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => self::booleansAsText($value),
            default => $value,
        }, $params);
    }

    /**
     * Encode request parameters as an application/x-www-form-urlencoded body.
     *
     * @param  array<array-key, mixed>  $params
     */
    public static function encode(array $params): string
    {
        $pairs = [];

        self::flatten(self::normalize($params), null, $pairs);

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
                $pairs[] = urlencode($name).'='.urlencode(self::stringify($value));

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

        foreach ($element as $key => $value) {
            if (is_array($value)) {
                continue;
            }

            if (array_key_exists($key, $previous)) {
                return [$key => $value] + $element;
            }
        }

        return $element;
    }

    /**
     * Convert a scalar parameter value to its string form.
     */
    protected static function stringify(mixed $value): string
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
