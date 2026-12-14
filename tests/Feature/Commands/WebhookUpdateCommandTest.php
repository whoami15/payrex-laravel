<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;

it('updates a webhook endpoint', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::sequence()
            ->push(loadFixture('webhook/created.json'))
            ->push(loadFixture('webhook/updated.json')),
    ]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_xxxxx'])
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/webhook-updated')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded', 'refund.created'])
        ->expectsQuestion('Description', 'Updated webhook endpoint')
        ->expectsPromptsTable(
            headers: ['Field', 'Value'],
            rows: [
                ['ID', 'wh_xxxxx'],
                ['URL', 'https://my-ecommerce.com/webhook-updated'],
                ['Status', 'enabled'],
                ['Events', "payment_intent.succeeded\nrefund.created"],
                ['Description', 'Updated webhook endpoint'],
                ['Created At', date('Y-m-d H:i:s', 1706056262)],
            ],
        )
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint updated successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx'
        && $request->method() === 'PUT'
    );
});

it('displays error message when webhook not found', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_nonexistent' => Http::response(loadFixture('errors/resource_not_found.json'), 404),
    ]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_nonexistent'])
        ->assertFailed()
        ->expectsOutputToContain('The resource with ID pi_nonexistent was not found.');
});

it('handles unknown webhook status gracefully', function () {
    $fixture = loadFixture('webhook/updated.json');
    $fixture['status'] = 'unknown_status';

    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::sequence()
            ->push(loadFixture('webhook/created.json'))
            ->push($fixture),
    ]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_xxxxx'])
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/webhook-updated')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded', 'refund.created'])
        ->expectsQuestion('Description', 'Updated webhook endpoint')
        ->assertSuccessful();
});

it('updates a webhook endpoint from options and keeps what is left out', function () {
    $fake = Payrex::fake(['GET webhooks/*' => ['url' => 'https://old.test/hook', 'events' => ['payment_intent.succeeded'], 'description' => 'Old']]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1', '--url' => 'https://new.test/hook'])
        ->assertSuccessful();

    $update = $fake->recorded(fn ($request) => $request->is('PUT', 'webhooks/wh_1'))[0];

    expect($update->params)->toBe([
        'url' => 'https://new.test/hook',
        'events' => ['payment_intent.succeeded'],
        'description' => 'Old',
    ]);
});

it('replaces the events of a webhook endpoint from options', function () {
    $fake = Payrex::fake(['GET webhooks/*' => ['url' => 'https://old.test/hook', 'events' => ['payment_intent.succeeded'], 'description' => 'Old']]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1', '--events' => ['refund.created'], '--description' => ''])
        ->assertSuccessful();

    $update = $fake->recorded(fn ($request) => $request->is('PUT', 'webhooks/wh_1'))[0];

    expect($update['url'])->toBe('https://old.test/hook')
        ->and($update['events'])->toBe(['refund.created'])
        ->and($update['description'])->toBe('');
});

it('asks which endpoint to update when no ID is given', function () {
    Payrex::fake(['GET webhooks' => [
        ['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled'],
        ['id' => 'wh_old', 'url' => 'https://old.test/payrex/webhook', 'status' => 'disabled'],
    ]]);

    $this->artisan('payrex:webhook-update', ['--description' => 'Shop'])
        ->expectsSearch(
            question: 'Which webhook endpoint do you want to update?',
            answer: 'wh_shop',
            search: 'wh_shop',
            answers: ['wh_shop' => 'wh_shop — https://shop.test/payrex/webhook (enabled)'],
        )
        ->assertSuccessful();

    Payrex::assertSent('PUT webhooks/wh_shop', ['description' => 'Shop']);
});

it('omits description when the existing webhook has none and --description is not passed', function () {
    $fake = Payrex::fake(['GET webhooks/*' => ['url' => 'https://old.test/hook', 'events' => ['payment_intent.succeeded'], 'description' => null]]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1', '--url' => 'https://new.test/hook'])
        ->assertSuccessful();

    $update = $fake->recorded(fn ($request) => $request->is('PUT', 'webhooks/wh_1'))[0];

    expect($update->params)->toBe([
        'url' => 'https://new.test/hook',
        'events' => ['payment_intent.succeeded'],
    ]);
});

it('validates CLI options before calling the PayRex API', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-update', [
        'id' => 'wh_1',
        '--url' => 'http://insecure.test/webhook',
    ])->assertFailed()->expectsOutputToContain('HTTPS');

    $this->artisan('payrex:webhook-update', [
        'id' => 'wh_1',
        '--no-interaction' => true,
    ])->assertFailed()->expectsOutputToContain('Pass at least one');

    // Invalid --url or missing ID in non-interactive mode must fail BEFORE calling GET /webhooks
    $this->artisan('payrex:webhook-update', [
        '--url' => 'http://insecure.test/webhook',
    ])->assertFailed()->expectsOutputToContain('HTTPS');

    $this->artisan('payrex:webhook-update', [
        '--url' => 'https://secure.test/webhook',
        '--no-interaction' => true,
    ])->assertFailed()->expectsOutputToContain('webhook endpoint ID');

    Payrex::assertNothingSent();
});
