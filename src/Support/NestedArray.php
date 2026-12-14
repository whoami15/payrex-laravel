<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use LegionHQ\LaravelPayrex\Data\DataObject;

/** @internal Shared by the payment builders and the testing fakes. */
final class NestedArray
{
    /**
     * Merge named keys recursively, reading data objects as arrays and replacing lists whole.
     *
     * Unlike array_replace_recursive(), a shorter list never keeps the rest of the list it replaces.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $incoming
     * @return array<array-key, mixed>
     */
    public static function merge(array $base, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            $existing = $base[$key] ?? null;

            if ($existing instanceof DataObject) {
                $existing = $existing->toArray();
            }

            if ($value instanceof DataObject) {
                $value = $value->toArray();
            }

            if (
                is_array($value)
                && is_array($existing)
                && $value !== []
                && $existing !== []
                && ! array_is_list($value)
                && ! array_is_list($existing)
            ) {
                $base[$key] = self::merge($existing, $value);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }
}
