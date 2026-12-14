<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Support;

use InvalidArgumentException;

/**
 * @internal
 */
final class Amount
{
    /**
     * Return an amount that is already in centavos, refusing one with a decimal point.
     *
     * A price in pesos has one, such as 3000.0 or the "3000.00" of a decimal cast. Sent as
     * centavos, the customer would pay 30 pesos instead of 3,000. Methods that take an
     * amount accept a float only to refuse it: PHP would cut "3000.00" to fit an int
     * parameter when the calling file has no strict_types.
     */
    public static function centavos(int|float|string $amount): int
    {
        $centavos = is_float($amount) ? null : Integer::parse($amount);

        if ($centavos === null) {
            $type = get_debug_type($amount);

            throw new InvalidArgumentException("PayRex amount must be an integer number of centavos; {$type} {$amount} given. Send (int) round(\$pesos * 100) for an amount in pesos, or (int) round(\$centavos) for one in centavos.");
        }

        return $centavos;
    }
}
