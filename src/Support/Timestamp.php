<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * @internal Shared Unix timestamp parser for DataObject and PayrexEvent.
 */
final class Timestamp
{
    /**
     * Parse a Unix timestamp value (int, whole representable float, or integer string) as a UTC CarbonImmutable.
     */
    public static function parse(mixed $value): ?CarbonImmutable
    {
        $timestamp = self::toInt($value);

        if ($timestamp === null || $timestamp <= 0) {
            return null;
        }

        try {
            return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Coerce a value to an integer when it is an int, whole representable float, or integer string.
     */
    protected static function toInt(mixed $value): ?int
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
     * Convert a float to an integer when it is a whole number an integer can hold.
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
