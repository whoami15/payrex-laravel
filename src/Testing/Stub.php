<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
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
        return self::isValidName($name) && is_file(self::path($name));
    }

    /**
     * Load the sample payload with the given name.
     *
     * @return array<array-key, mixed>
     */
    public static function load(string $name): array
    {
        if (! self::isValidName($name)) {
            throw new InvalidArgumentException("Unknown PayRex stub [{$name}].");
        }

        if (isset(self::$loaded[$name])) {
            return self::$loaded[$name];
        }

        if (! is_file(self::path($name))) {
            throw new InvalidArgumentException("Unknown PayRex stub [{$name}].");
        }

        $payload = json_decode((string) file_get_contents(self::path($name)), true, 512, JSON_THROW_ON_ERROR);

        if (! is_array($payload)) {
            throw new InvalidArgumentException("PayRex stub [{$name}] is not a JSON object.");
        }

        return self::$loaded[$name] = $payload;
    }

    /**
     * Deep-merge associative array overrides onto a payload while replacing list values whole.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    public static function mergeOverride(array $base, array $override): array
    {
        foreach ($override as $key => $value) {
            $existing = $base[$key] ?? null;

            if (
                is_array($value)
                && is_array($existing)
                && $value !== []
                && $existing !== []
                && ! array_is_list($value)
                && ! array_is_list($existing)
            ) {
                $base[$key] = self::mergeOverride($existing, $value);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    /**
     * Keep future deadline/expiration timestamps relative to now so sample payloads
     * are never prematurely expired, uncapturable, or overdue as real time advances.
     *
     * @param  array<array-key, mixed>  $stub
     * @return array<array-key, mixed>
     */
    public static function withFreshTimestamps(string $stubName, array $stub): array
    {
        $now = CarbonImmutable::now();

        return match ($stubName) {
            'payment_intent' => array_replace($stub, [
                'capture_before_at' => ($stub['status'] ?? null) === 'awaiting_capture'
                    ? $now->addDays(7)->getTimestamp()
                    : null,
            ]),
            'checkout_session' => array_replace($stub, [
                'expires_at' => $now->addHours(24)->getTimestamp(),
            ]),
            'customer_session' => array_replace($stub, [
                'expired_at' => $now->addHours(24)->getTimestamp(),
            ]),
            'billing_statement' => array_replace($stub, [
                'due_at' => $now->addDays(30)->getTimestamp(),
            ]),
            default => $stub,
        };
    }

    /**
     * Synchronize derived identifiers (client_secret, hosted url, billing_statement_url) when an ID changes.
     *
     * Keys explicitly provided in $explicitOverrides are left untouched.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array<array-key, mixed>  $explicitOverrides
     * @return array<array-key, mixed>
     */
    public static function syncDerivedIdentifiers(
        array $payload,
        string $previousId,
        string $newId,
        array $explicitOverrides = [],
    ): array {
        if ($previousId === '' || $newId === '' || $previousId === $newId) {
            return $payload;
        }

        $clientSecret = $payload['client_secret'] ?? null;

        if (is_string($clientSecret) && str_starts_with($clientSecret, "{$previousId}_secret_")) {
            $newSecret = Str::replaceStart($previousId, $newId, $clientSecret);

            if (! array_key_exists('client_secret', $explicitOverrides)) {
                $payload['client_secret'] = $newSecret;
            }

            if (
                ! array_key_exists('url', $explicitOverrides)
                && is_string($payload['url'] ?? null)
                && str_contains($payload['url'], $clientSecret)
            ) {
                $payload['url'] = str_replace($clientSecret, $newSecret, $payload['url']);
            }
        }

        if (
            ! array_key_exists('billing_statement_url', $explicitOverrides)
            && is_string($payload['billing_statement_url'] ?? null)
            && str_contains($payload['billing_statement_url'], $previousId)
        ) {
            $payload['billing_statement_url'] = str_replace($previousId, $newId, $payload['billing_statement_url']);
        }

        return $payload;
    }

    /**
     * Ensure a stub name contains only safe lowercase identifier characters.
     */
    protected static function isValidName(string $name): bool
    {
        return preg_match('/^[a-z0-9_]+$/', $name) === 1;
    }

    /**
     * Get the path of the sample payload with the given name.
     */
    protected static function path(string $name): string
    {
        return __DIR__."/../../stubs/{$name}.json";
    }
}
