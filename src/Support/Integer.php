<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use InvalidArgumentException;

/** @internal Shared by data objects, FormEncoder, CheckoutBuilder and Timestamp. */
final class Integer
{
    /**
     * Coerce a value to an integer when it is an int, whole representable float, or integer string.
     */
    public static function parse(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return self::floatToInt($value);
        }

        if (! is_string($value)) {
            return null;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return $integer === false ? null : $integer;
    }

    /**
     * Return a quantity as an integer, refusing one with a fraction, which PHP would cut to fit an int parameter.
     */
    public static function quantity(int|float|string $quantity): int
    {
        return self::parse(is_numeric($quantity) ? $quantity + 0 : $quantity)
            ?? throw new InvalidArgumentException("PayRex quantity must be a whole number; {$quantity} given. For a weight or a length, send one item with its total amount.");
    }

    /**
     * Convert a float to an integer when it is a whole number an integer can hold.
     *
     * The checks come before the cast because PHP 8.5 and later warn when a
     * cast cannot represent the float. NAN is not a whole number and the
     * infinities are out of range, so neither reaches the cast. The upper
     * bound is exclusive: (float) PHP_INT_MAX rounds up to 2^63, which no
     * integer holds.
     */
    protected static function floatToInt(float $value): ?int
    {
        if ($value !== floor($value)) {
            return null;
        }

        if ($value < (float) PHP_INT_MIN) {
            return null;
        }

        if ($value >= (float) PHP_INT_MAX) {
            return null;
        }

        return (int) $value;
    }
}
