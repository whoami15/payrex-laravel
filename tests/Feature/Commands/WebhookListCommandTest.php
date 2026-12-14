<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;

it('displays webhook endpoints in a table', function () {
    Http::fake(['https://api.payrexhq.com/webhooks*' => Http::response(loadFixture('webhook/list.json'))]);

    $this->artisan('payrex:webhook-list')
        ->expectsPromptsTable(
            headers: ['ID', 'URL', 'Status', 'Events', 'Created At'],
            rows: [
                ['wh_xxxxx', 'https://my-ecommerce.com/send-shipments', 'enabled', '1 event', date('Y-m-d H:i:s', 1706056262)],
                ['wh_yyyyy', 'https://staging.my-ecommerce.com/webhooks', 'disabled', '2 events', date('Y-m-d H:i:s', 1706056300)],
            ],
        )
        ->assertSuccessful();
});

it('displays error message on authentication failure', function () {
    Http::fake(['https://api.payrexhq.com/webhooks*' => Http::response(loadFixture('errors/authentication.json'), 401)]);

    $this->artisan('payrex:webhook-list')
        ->assertFailed()
        ->expectsOutputToContain('Provide a valid API key.');
});

it('handles empty webhook list', function () {
    Http::fake(['https://api.payrexhq.com/webhooks*' => Http::response(['resource' => 'list', 'data' => [], 'has_more' => false])]);

    $this->artisan('payrex:webhook-list')
        ->assertSuccessful()
        ->expectsOutputToContain('No webhook endpoints found.');
});

it('lists the webhook endpoints of every page', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks?limit=100' => Http::response([...loadFixture('webhook/list.json'), 'has_more' => true]),
        'https://api.payrexhq.com/webhooks?limit=100&after=wh_yyyyy' => Http::response([
            'resource' => 'list',
            'data' => [[...loadFixture('webhook/created.json'), 'id' => 'wh_zzzzz']],
            'has_more' => false,
        ]),
    ]);

    $this->artisan('payrex:webhook-list')
        ->expectsPromptsTable(
            headers: ['ID', 'URL', 'Status', 'Events', 'Created At'],
            rows: [
                ['wh_xxxxx', 'https://my-ecommerce.com/send-shipments', 'enabled', '1 event', date('Y-m-d H:i:s', 1706056262)],
                ['wh_yyyyy', 'https://staging.my-ecommerce.com/webhooks', 'disabled', '2 events', date('Y-m-d H:i:s', 1706056300)],
                ['wh_zzzzz', 'https://my-ecommerce.com/send-shipments', 'enabled', '1 event', date('Y-m-d H:i:s', 1706056262)],
            ],
        )
        ->assertSuccessful();

    Http::assertSentCount(2);
});

it('displays error message when PayRex cannot be reached', function () {
    Http::fake(['https://api.payrexhq.com/webhooks*' => Http::failedConnection()]);

    $this->artisan('payrex:webhook-list')
        ->assertFailed()
        ->expectsOutputToContain('No response from PayRex');
});

it('shows a dash for an endpoint without a creation date', function () {
    Payrex::fake(['GET webhooks' => [[
        'id' => 'wh_1',
        'url' => 'https://shop.test/webhook',
        'status' => 'enabled',
        'events' => ['payment_intent.succeeded'],
        'created_at' => null,
    ]]]);

    $this->artisan('payrex:webhook-list')
        ->expectsPromptsTable(
            headers: ['ID', 'URL', 'Status', 'Events', 'Created At'],
            rows: [['wh_1', 'https://shop.test/webhook', 'enabled', '1 event', '-']],
        )
        ->assertSuccessful();
});
