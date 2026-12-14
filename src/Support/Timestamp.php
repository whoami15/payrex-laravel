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
        $timestamp = Integer::parse($value);

        if ($timestamp === null || $timestamp <= 0) {
            return null;
        }

        try {
            return CarbonImmutable::createFromTimestamp($timestamp, 'UTC');
        } catch (Throwable) {
            return null;
        }
    }
}
