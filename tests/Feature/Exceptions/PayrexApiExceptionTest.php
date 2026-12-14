<?php

declare(strict_types=1);

use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;

it('logs the PayRex request ID, status and errors when Laravel reports the exception', function () {
    $logged = [];
    Log::listen(function (MessageLogged $message) use (&$logged): void {
        $logged[] = $message;
    });

    report(PayrexApiException::create([
        'errors' => [['code' => 'parameter_below_minimum', 'detail' => 'The amount must be at least 2000.', 'parameter' => 'amount']],
    ], 400, 'req_xxxxx'));

    expect($logged)->toHaveCount(1)
        ->and($logged[0]->message)->toBe('The amount must be at least 2000.')
        ->and($logged[0]->context['exception'])->toBeInstanceOf(InvalidRequestException::class)
        ->and($logged[0]->context['payrex_status'])->toBe(400)
        ->and($logged[0]->context['payrex_request_id'])->toBe('req_xxxxx')
        ->and($logged[0]->context['payrex_errors'])->toBe([
            ['code' => 'parameter_below_minimum', 'parameter' => 'amount', 'detail' => 'The amount must be at least 2000.'],
        ]);
});
