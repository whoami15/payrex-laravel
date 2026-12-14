<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * @internal
 */
final class Stub
{
    /** @var array<string, array<array-key, mixed>> */
    protected static array $loaded = [];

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
     * Get the attributes of a payment intent that change when it succeeds, with the payment that paid it.
     *
     * The payment and its method are named after the payment intent: `pi_123` is paid by `pay_123` with `pm_123`.
     *
     * @param  array<array-key, mixed>  $paymentIntent
     * @return array<string, mixed>
     */
    public static function succeededPaymentIntent(array $paymentIntent): array
    {
        $id = is_string($paymentIntent['id'] ?? null) ? $paymentIntent['id'] : 'pi_xxxxx';
        $amountReceived = ($paymentIntent['amount_received'] ?? 0) ?: ($paymentIntent['amount'] ?? null);

        // PayRex leaves these fields out of the payment inside a payment intent
        $payment = Arr::except(self::load('payment'), [
            'consolidated_net_amount',
            'consolidated_status',
            'customer',
            'origin',
            'payment_method.payment_method_type',
        ]);

        return [
            'status' => 'succeeded',
            'amount_received' => $amountReceived,
            'capture_before_at' => null,
            'payment_method_id' => $paymentIntent['payment_method_id'] ?? Str::replaceStart('pi_', 'pm_', $id),
            'latest_payment' => array_replace($payment, [
                'id' => Str::replaceStart('pi_', 'pay_', $id),
                'amount' => $amountReceived,
                'net_amount' => $amountReceived,
                'currency' => $paymentIntent['currency'] ?? null,
                'description' => $paymentIntent['description'] ?? null,
                'payment_intent_id' => $id,
            ]),
        ];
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

    protected static function isValidName(string $name): bool
    {
        return preg_match('/^[a-z0-9_]+$/', $name) === 1;
    }

    protected static function path(string $name): string
    {
        return __DIR__."/../../stubs/{$name}.json";
    }
}
