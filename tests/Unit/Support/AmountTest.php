<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Support\Amount;

it('converts major units to centavos without floating-point precision loss', function (int|float|string $input, int $expected) {
    expect(Amount::toCentavos($input))->toBe($expected);
})->with([
    'integer pesos' => [100, 10000],
    'zero int' => [0, 0],
    'negative zero float' => [-0.0, 0],
    'classic float 19.99' => [19.99, 1999],
    'classic float 100.5' => [100.5, 10050],
    'float addition 0.1 + 0.2' => [0.1 + 0.2, 30],
    'large float 2.09M+' => [2097152.99, 209715299],
    'large float 5M' => [5000000.99, 500000099],
    'large float 10M' => [9999999.99, 999999999],
    'string decimal' => ['999.95', 99995],
    'string with trailing zeros' => ['12.5000', 1250],
    'string zero' => ['0.00', 0],
]);

it('rejects negative, malformed, overflowing, or overly precise amounts', function (int|float|string $input) {
    Amount::toCentavos($input);
})->with([
    'negative int' => [-10],
    'negative float' => [-1.5],
    'negative string' => ['-10.00'],
    'three decimal places string' => ['10.125'],
    'three decimal places float' => [19.999],
    'tiny sub-centavo float' => [1e-11],
    'near-integer sub-centavo float' => [19.99999999999],
    'infinite float' => [INF],
    'nan float' => [NAN],
    'int overflow PHP_INT_MAX' => [PHP_INT_MAX],
    'int overflow threshold + 1' => [intdiv(PHP_INT_MAX, 100) + 1],
    'non-numeric string' => ['abc'],
    'empty string' => [''],
])->throws(InvalidArgumentException::class);

it('converts centavos to major units, exact decimal strings, and formatted currency strings', function () {
    expect(Amount::toMajor(99950))->toBe(999.5)
        ->and(Payrex::toMajor(99950))->toBe(999.5)
        ->and(Amount::toDecimal(99950))->toBe('999.50')
        ->and(Payrex::toDecimal(99950))->toBe('999.50')
        ->and(Amount::toDecimal(-500005))->toBe('-5000.05')
        ->and(Amount::format(99950))->toBe('₱999.50')
        ->and(Amount::format(1234567, 'PHP'))->toBe('₱12,345.67')
        ->and(Amount::format(-5000, 'PHP'))->toBe('-₱50.00')
        ->and(Amount::format(2500, 'USD'))->toBe('USD 25.00')
        ->and(Amount::format(2500, ''))->toBe('₱25.00')
        ->and(Amount::format(PHP_INT_MAX, 'PHP'))->toBe('₱92,233,720,368,547,758.07')
        ->and(Amount::format(PHP_INT_MIN, 'PHP'))->toBe('-₱92,233,720,368,547,758.08');
});

it('supports custom currency formatting via Payrex::formatAmountUsing()', function () {
    Payrex::formatAmountUsing(fn (int $centavos, string $currency): string => "{$currency} ".Amount::toDecimal($centavos));

    $payment = Payment::from(['id' => 'pay_1', 'amount' => 123450, 'currency' => 'PHP']);

    expect(Payrex::formatAmount(123450))->toBe('PHP 1234.50')
        ->and($payment->formattedAmount())->toBe('PHP 1234.50');

    Payrex::formatAmountUsing(null);

    expect(Payrex::formatAmount(123450))->toBe('₱1,234.50');
});
