<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use InvalidArgumentException;

/**
 * @internal
 */
final class Stub
{
    /** @var array<string, array<array-key, mixed>> */
    protected static array $loaded = [];

    /**
     * Determine if a sample payload with the given name ships with the package.
     */
    public static function exists(string $name): bool
    {
        return is_file(self::path($name));
    }

    /**
     * Load the sample payload with the given name.
     *
     * @return array<array-key, mixed>
     */
    public static function load(string $name): array
    {
        if (isset(self::$loaded[$name])) {
            return self::$loaded[$name];
        }

        if (! self::exists($name)) {
            throw new InvalidArgumentException("Unknown PayRex stub [{$name}].");
        }

        $payload = json_decode((string) file_get_contents(self::path($name)), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new InvalidArgumentException("PayRex stub [{$name}] is not a JSON object.");
        }

        return self::$loaded[$name] = $payload;
    }

    /**
     * Get the path of the sample payload with the given name.
     */
    protected static function path(string $name): string
    {
        return __DIR__."/../../stubs/{$name}.json";
    }
}
