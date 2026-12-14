<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use Closure;
use InvalidArgumentException;

final class Amount
{
    /**
     * Optional custom formatter callback invoked by Amount::format().
     *
     * @var (Closure(int, string): string)|null
     */
    protected static ?Closure $formatter = null;

    /**
     * Convert an amount in major currency units (for example pesos like 999.50 or "999.50") to integer centavos.
     *
     * Parses strings exactly and validates floats with relative IEEE-754
     * tolerance so values like 19.99 or 5000000.99 never drift or fail falsely,
     * while true sub-centavo fractions like 19.999 or 1e-11 are rejected.
     */
    public static function toCentavos(int|float|string $amount): int
    {
        if (is_int($amount)) {
            if ($amount < 0) {
                throw new InvalidArgumentException("PayRex amount must be non-negative; {$amount} given.");
            }

            if ($amount > intdiv(PHP_INT_MAX, 100)) {
                throw new InvalidArgumentException("PayRex amount [{$amount}] is too large.");
            }

            return $amount * 100;
        }

        if (is_float($amount)) {
            return self::floatToCentavos($amount);
        }

        $raw = trim($amount);

        if (preg_match('/^\d+(?:\.\d+)?$/', $raw) !== 1) {
            throw new InvalidArgumentException("PayRex amount must be a non-negative decimal number; [{$amount}] given.");
        }

        [$whole, $fraction] = array_pad(explode('.', $raw, 2), 2, '');

        if (strlen($fraction) > 2 && rtrim(substr($fraction, 2), '0') !== '') {
            throw new InvalidArgumentException("PayRex amount [{$amount}] has more than 2 decimal places.");
        }

        $cents = str_pad(substr($fraction, 0, 2), 2, '0');
        $combined = ltrim($whole.$cents, '0');

        if ($combined === '') {
            return 0;
        }

        $centavos = filter_var($combined, FILTER_VALIDATE_INT);

        if ($centavos === false) {
            throw new InvalidArgumentException("PayRex amount [{$amount}] is too large.");
        }

        return $centavos;
    }

    /**
     * Convert integer centavos to major currency units (for example 99950 -> 999.5).
     */
    public static function toMajor(int $centavos): float
    {
        return $centavos / 100;
    }

    /**
     * Convert integer centavos to an exact plain decimal string without symbols or thousands separators (for example 99950 -> "999.50").
     */
    public static function toDecimal(int $centavos): string
    {
        $prefix = $centavos < 0 ? '-' : '';
        $whole = intdiv($centavos, 100);
        $fraction = abs($centavos % 100);
        $wholeDigits = ltrim((string) $whole, '-');

        return sprintf('%s%s.%02d', $prefix, $wholeDigits, $fraction);
    }

    /**
     * Register a custom currency formatter for Amount::format() and all DTO formatted*() helpers.
     *
     * Pass null to restore the built-in exact integer formatter.
     *
     * @param  (Closure(int, string): string)|null  $formatter
     */
    public static function formatUsing(?Closure $formatter): void
    {
        self::$formatter = $formatter;
    }

    /**
     * Format an integer centavo amount for human display (for example 99950, "PHP" -> "₱999.50").
     *
     * Uses exact integer arithmetic so values near PHP_INT_MAX or PHP_INT_MIN
     * never suffer floating-point rounding drift. PHP renders with "₱", and any
     * other currency code renders as "{CODE} {amount}" unless customized via formatUsing().
     */
    public static function format(int $centavos, string $currency = 'PHP'): string
    {
        $code = self::normalizeCurrency($currency);

        if (self::$formatter !== null) {
            return (self::$formatter)($centavos, $code);
        }

        $prefix = $centavos < 0 ? '-' : '';
        $whole = intdiv($centavos, 100);
        $fraction = abs($centavos % 100);
        $wholeDigits = ltrim((string) $whole, '-');
        $formatted = sprintf('%s.%02d', self::groupThousands($wholeDigits), $fraction);

        if ($code === 'PHP') {
            return "{$prefix}₱{$formatted}";
        }

        return "{$prefix}{$code} {$formatted}";
    }

    /**
     * Normalize a currency code to uppercase, defaulting blank values to PHP.
     */
    protected static function normalizeCurrency(string $currency): string
    {
        $code = strtoupper(trim($currency));

        return $code === '' ? 'PHP' : $code;
    }

    /**
     * Convert a non-negative float in major currency units to exact integer centavos.
     */
    protected static function floatToCentavos(float $amount): int
    {
        if (! is_finite($amount) || $amount < 0.0) {
            throw new InvalidArgumentException("PayRex amount must be a non-negative decimal number; [{$amount}] given.");
        }

        if ($amount === 0.0) {
            return 0;
        }

        $scaled = $amount * 100.0;

        if (! is_finite($scaled) || $scaled >= (float) PHP_INT_MAX) {
            throw new InvalidArgumentException("PayRex amount [{$amount}] is too large.");
        }

        $rounded = round($scaled);

        if ($rounded === 0.0) {
            throw new InvalidArgumentException("PayRex amount [{$amount}] has more than 2 decimal places.");
        }

        $tolerance = max(1e-11, abs($scaled) * PHP_FLOAT_EPSILON * 16.0);

        if (abs($scaled - $rounded) > $tolerance) {
            throw new InvalidArgumentException("PayRex amount [{$amount}] has more than 2 decimal places.");
        }

        return (int) $rounded;
    }

    /**
     * Insert comma thousands separators into a string of ASCII digits.
     */
    protected static function groupThousands(string $digits): string
    {
        return strrev(implode(',', str_split(strrev($digits), 3)));
    }
}
