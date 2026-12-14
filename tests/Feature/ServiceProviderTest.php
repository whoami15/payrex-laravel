<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Transport\HttpTransport;
use LegionHQ\LaravelPayrex\Transport\Transport;

it('registers the payrex client as a singleton', function () {
    $client = app(PayrexClient::class);

    expect($client)->toBeInstanceOf(PayrexClient::class);
    expect(app(PayrexClient::class))->toBe($client);
});

it('resolves the payrex alias', function () {
    expect(app('payrex'))->toBeInstanceOf(PayrexClient::class);
});

it('binds the HTTP transport as a singleton', function () {
    expect(app(Transport::class))->toBeInstanceOf(HttpTransport::class)
        ->and(app(Transport::class))->toBe(app(Transport::class));
});
