<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use BackedEnum;
use DateTimeInterface;
use Illuminate\Contracts\Support\Arrayable;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Support\Amount;
use LegionHQ\LaravelPayrex\Support\Integer;
use Stringable;

/**
 * @internal
 */
final class FormEncoder
{
    /**
     * Parameters made of named fields, which mean the same empty as left out, as metadata does. Any other empty array is an empty list.
     */
    protected const FIELD_GROUPS = [
        'address',
        'bdo_installment',
        'billing_details',
        'card',
        'components',
        'payment_element',
        'payment_method_options',
        'payment_settings',
    ];

    /**
     * Parameters that are always sent as a list, without the keys of the array.
     */
    protected const LISTS = [
        'allowed_bins',
        'allowed_funding',
        'events',
        'installment_types',
        'line_items',
        'payment_methods',
        'payment_terms',
    ];

    /**
     * Parameters that hold an amount in centavos.
     */
    protected const AMOUNTS = ['amount', 'unit_price'];

    /**
     * Normalize request parameters into plain values ready for encoding.
     *
     * Collections and Eloquent models convert to text as JSON, which PayRex
     * would take as the value, so they are refused like any other object.
     *
     * An array whose keys are all integers becomes a list in its own order,
     * so an array that was filtered (`[3 => …, 7 => …]`) is still sent as a
     * list. Metadata keeps its keys, because PayRex stores numeric ones.
     *
     * An empty list is refused. A form request cannot carry one, so an empty
     * `allowed_bins` would reach PayRex as no limit and every card would pass.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $params
     * @param  int|string|null  $name  The parameter that holds $params, or null for the request itself
     * @return array<TKey, mixed>
     */
    public static function normalize(array $params, int|string|null $name = null): array
    {
        $normalized = [];

        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }

            $normalizedValue = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof DateTimeInterface => $value->getTimestamp(),
                $value instanceof Stringable && ! $value instanceof Arrayable => (string) $value,
                $value instanceof DataObject => self::normalize($value->toArray(), $key),
                is_array($value) => self::normalize($value, $key),
                is_scalar($value) => $value,
                default => throw new InvalidArgumentException(sprintf(
                    'PayRex parameters must be scalars, enums, dates or arrays; %s given.',
                    get_debug_type($value),
                )),
            };

            if ($name !== 'metadata' && (is_float($normalizedValue) || is_string($normalizedValue))) {
                $normalizedValue = match (true) {
                    in_array($key, self::AMOUNTS, true) => Amount::centavos($normalizedValue),
                    $key === 'quantity' => Integer::quantity($normalizedValue),
                    default => $normalizedValue,
                };
            }

            if ($normalizedValue !== []) {
                $normalized[$key] = $normalizedValue;
            }
        }

        if ($name === 'metadata') {
            return $normalized;
        }

        if (! in_array($name, self::LISTS, true) && array_filter(array_keys($params), is_string(...)) !== []) {
            return $normalized;
        }

        if ($normalized === [] && $name !== null && ! in_array($name, self::FIELD_GROUPS, true)) {
            throw new InvalidArgumentException("PayRex parameter [{$name}] is an empty list, which a form request cannot send. Leave it out or give it at least one value.");
        }

        return array_values($normalized);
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
            if (! array_key_exists($key, $previous)) {
                continue;
            }

            if (! is_array($value)) {
                return [$key => $value] + $element;
            }

            $fallbackArrayKey ??= $key;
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

    /**
     * Convert metadata to the text PayRex stores for it, keeping only the entries whose values are text, numbers, or booleans.
     *
     * @param  array<array-key, mixed>  $metadata
     * @return array<string, string>
     */
    public static function stringifyMetadata(array $metadata): array
    {
        $stringified = [];

        foreach ($metadata as $key => $value) {
            if (is_scalar($value)) {
                $stringified[(string) $key] = self::stringify($value);
            }
        }

        return $stringified;
    }
}
