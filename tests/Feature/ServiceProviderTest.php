<?php

declare(strict_types=1);

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Artisan;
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

it('describes the configuration in php artisan about without showing a key', function () {
    config()->set('payrex.retries', '2');

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);
    $output = Artisan::output();

    expect(json_decode($output, true))->toBe(['payrex' => [
        'version' => InstalledVersions::getPrettyVersion('legionhq/laravel-payrex'),
        'secret_key' => 'test',
        'public_key' => 'test',
        'currency' => 'PHP',
        'webhook_route' => true,
        'webhook_secret' => true,
        'webhook_deduplication' => true,
        'get_retries' => 2,
    ]])
        ->and($output)->not->toContain('sk_test_12345')
        ->and($output)->not->toContain('pk_test_12345')
        ->and($output)->not->toContain('whsk_test_secret');
});

it('shows the webhook route, the deduplication cache and a missing webhook secret in php artisan about', function () {
    config()->set('payrex.webhook.secret', '');
    config()->set('cache.default', 'array');

    $this->artisan('about', ['--only' => 'payrex'])
        ->expectsOutputToContain('POST /payrex/webhook')
        ->expectsOutputToContain('ON (array cache)')
        ->expectsOutputToContain('NOT SET')
        ->assertSuccessful();
});

it('flags a public key for another mode than the secret key in php artisan about', function () {
    config()->set('payrex.secret_key', 'sk_live_12345');

    $this->artisan('about', ['--only' => 'payrex'])
        ->expectsOutputToContain('test, but the secret key is live')
        ->assertSuccessful();
});

it('says when a key is not set or has a prefix PayRex does not use in php artisan about', function () {
    config()->set('payrex.secret_key', '');
    config()->set('payrex.public_key', 'not_a_payrex_key');
    config()->set('payrex.webhook.enabled', false);
    config()->set('payrex.webhook.deduplicate', false);

    Artisan::call('about', ['--only' => 'payrex', '--json' => true]);

    expect(json_decode(Artisan::output(), true)['payrex'])
        ->toMatchArray([
            'secret_key' => 'not set',
            'public_key' => 'unrecognized',
            'webhook_route' => false,
            'webhook_deduplication' => false,
        ]);
});
