<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;

it('disables an enabled webhook endpoint', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::response(loadFixture('webhook/created.json')),
        'https://api.payrexhq.com/webhooks/wh_xxxxx/disable' => Http::response(loadFixture('webhook/disabled.json')),
    ]);

    $this->artisan('payrex:webhook-toggle', ['id' => 'wh_xxxxx'])
        ->expectsPromptsTable(
            headers: ['Field', 'Value'],
            rows: [
                ['ID', 'wh_xxxxx'],
                ['URL', 'https://my-ecommerce.com/send-shipments'],
                ['Status', 'disabled'],
                ['Events', 'payment_intent.succeeded'],
                ['Description', 'This is the webhook used for sending shipments after receiving successfully paid payments'],
                ['Created At', date('Y-m-d H:i:s', 1706056262)],
            ],
        )
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint disabled successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx/disable'
        && $request->method() === 'POST'
    );
});

it('enables a disabled webhook endpoint', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::response(loadFixture('webhook/disabled.json')),
        'https://api.payrexhq.com/webhooks/wh_xxxxx/enable' => Http::response(loadFixture('webhook/enabled.json')),
    ]);

    $this->artisan('payrex:webhook-toggle', ['id' => 'wh_xxxxx'])
        ->expectsPromptsTable(
            headers: ['Field', 'Value'],
            rows: [
                ['ID', 'wh_xxxxx'],
                ['URL', 'https://my-ecommerce.com/send-shipments'],
                ['Status', 'enabled'],
                ['Events', 'payment_intent.succeeded'],
                ['Description', 'This is the webhook used for sending shipments after receiving successfully paid payments'],
                ['Created At', date('Y-m-d H:i:s', 1706056262)],
            ],
        )
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint enabled successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx/enable'
        && $request->method() === 'POST'
    );
});

it('displays error message when webhook not found', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_nonexistent' => Http::response(loadFixture('errors/resource_not_found.json'), 404),
    ]);

    $this->artisan('payrex:webhook-toggle', ['id' => 'wh_nonexistent'])
        ->assertFailed()
        ->expectsOutputToContain('Payment intent with id pi_doesnotexist does not exist. Provide a valid payment intent id.');
});

it('handles unknown webhook status gracefully', function () {
    $retrieveFixture = loadFixture('webhook/disabled.json');
    $retrieveFixture['status'] = 'unknown_status';

    $enableFixture = loadFixture('webhook/enabled.json');
    $enableFixture['status'] = 'unknown_status';

    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::response($retrieveFixture),
        'https://api.payrexhq.com/webhooks/wh_xxxxx/enable' => Http::response($enableFixture),
    ]);

    $this->artisan('payrex:webhook-toggle', ['id' => 'wh_xxxxx'])
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint updated successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx/enable'
        && $request->method() === 'POST'
    );
});

it('asks which endpoint to toggle when no ID is given', function () {
    Payrex::fake(['GET webhooks' => [
        ['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled'],
        ['id' => 'wh_old', 'url' => 'https://old.test/payrex/webhook', 'status' => 'disabled'],
    ]]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsSearch(
            question: 'Which webhook endpoint do you want to enable or disable?',
            answer: 'wh_old',
            search: 'OLD.test',
            answers: ['wh_old' => 'wh_old — https://old.test/payrex/webhook (disabled)'],
        )
        ->assertSuccessful();

    Payrex::assertSent('GET webhooks', ['limit' => 100]);
    Payrex::assertSent('GET webhooks/wh_old');
});

it('offers every endpoint, across pages, when the search is empty', function () {
    Payrex::fake(['GET webhooks' => PayrexFake::sequence(
        ['has_more' => true, 'data' => [['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled']]],
        ['data' => [['id' => 'wh_old', 'url' => 'https://old.test/payrex/webhook', 'status' => 'disabled']]],
    )]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsSearch(
            question: 'Which webhook endpoint do you want to enable or disable?',
            answer: 'wh_shop',
            search: '',
            answers: [
                'wh_shop' => 'wh_shop — https://shop.test/payrex/webhook (enabled)',
                'wh_old' => 'wh_old — https://old.test/payrex/webhook (disabled)',
            ],
        )
        ->assertSuccessful();
});

it('offers every endpoint when a plain prompt answers the search with nothing', function () {
    Payrex::fake(['GET webhooks' => [
        ['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled'],
        ['id' => 'wh_old', 'url' => 'https://old.test/payrex/webhook', 'status' => 'disabled'],
    ]]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsQuestion('Which webhook endpoint do you want to enable or disable?', null)
        ->expectsChoice('Which webhook endpoint do you want to enable or disable?', 'wh_old', [
            'wh_shop' => 'wh_shop — https://shop.test/payrex/webhook (enabled)',
            'wh_old' => 'wh_old — https://old.test/payrex/webhook (disabled)',
        ])
        ->assertSuccessful();

    Payrex::assertSent('GET webhooks/wh_old');
});

it('shows that it is listing the endpoints', function () {
    Payrex::fake(['GET webhooks' => [['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled']]]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsOutputToContain('Fetching webhook endpoints...')
        ->expectsSearch(
            question: 'Which webhook endpoint do you want to enable or disable?',
            answer: 'wh_shop',
            search: 'shop',
            answers: ['wh_shop' => 'wh_shop — https://shop.test/payrex/webhook (enabled)'],
        )
        ->assertSuccessful();
});

it('asks for the ID when the endpoints cannot be listed', function () {
    Payrex::fake(['GET webhooks' => PayrexFake::error(401, 'authentication_invalid', 'Invalid API key.')]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsOutputToContain('Could not list the webhook endpoints: Invalid API key.')
        ->expectsQuestion('What is the webhook endpoint ID?', 'wh_typed')
        ->assertSuccessful();

    Payrex::assertSent('GET webhooks/wh_typed');
});

it('asks for the ID when the account has no endpoints', function () {
    Payrex::fake(['GET webhooks' => ['data' => []]]);

    $this->artisan('payrex:webhook-toggle')
        ->expectsOutputToContain('PayRex has no webhook endpoints for this API key.')
        ->expectsQuestion('What is the webhook endpoint ID?', 'wh_typed')
        ->assertSuccessful();
});

it('fails cleanly before calling the PayRex API when non-interactive without an endpoint ID', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-toggle', ['--no-interaction' => true])
        ->assertFailed()
        ->expectsOutputToContain('webhook endpoint ID');

    Payrex::assertNothingSent();
});
