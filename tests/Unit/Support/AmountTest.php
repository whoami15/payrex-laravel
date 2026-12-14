<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Support\Amount;

it('refuses an amount with a decimal point as a number of centavos', function (float|string $amount, string $given) {
    expect(fn () => Amount::centavos($amount))->toThrow(
        InvalidArgumentException::class,
        "PayRex amount must be an integer number of centavos; {$given} given. Send (int) round(\$pesos * 100) for an amount in pesos, or (int) round(\$centavos) for one in centavos.",
    );
})->with([
    'whole pesos' => [3000.0, 'float 3000'],
    'pesos and centavos' => [2999.5, 'float 2999.5'],
    'text' => ['3000.00', 'string 3000.00'],
]);
