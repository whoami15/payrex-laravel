<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use Symfony\Component\Console\Tester\CommandTester;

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
        ->expectsOutputToContain('Payment intent with id pi_doesnotexist does not exist. Provide a valid payment intent id.');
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

it('refuses a blank URL or events option', function (array $options, string $message) {
    Payrex::fake();

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1', ...$options])
        ->assertFailed()
        ->expectsOutputToContain($message);

    Payrex::assertNothingSent();
})->with([
    'URL' => [['--url' => ' '], 'The --url option cannot be empty.'],
    'events' => [['--events' => [' , ']], 'must include at least one event type'],
]);

it('keeps an event this package does not know selectable', function () {
    Payrex::fake(['GET webhooks/*' => ['events' => ['future.event']]]);

    $choices = collect(WebhookEventType::cases())
        ->mapWithKeys(fn (WebhookEventType $type): array => [$type->value => Str::headline(Str::before($type->value, '.')).' — '.Str::after($type->value, '.')])
        ->put('future.event', 'future.event')
        ->all();

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1'])
        ->expectsQuestion('Webhook URL', 'https://shop.test/webhook')
        ->expectsChoice('Which events should this webhook listen to?', ['future.event'], $choices)
        ->expectsQuestion('Description', '')
        ->assertSuccessful();

    Payrex::assertSent('PUT webhooks/wh_1', ['events' => ['future.event']]);
});

it('trims the URL and events given as options', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-update', [
        'id' => 'wh_1',
        '--url' => ' https://shop.test/new ',
        '--events' => [' refund.created '],
    ])->assertSuccessful();

    Payrex::assertSent('PUT webhooks/wh_1', ['url' => 'https://shop.test/new', 'events' => ['refund.created']]);
});

it('clears a description that is emptied at the prompt', function () {
    Payrex::fake(['GET webhooks/*' => ['description' => 'Old', 'events' => ['refund.created']]]);

    $this->artisan('payrex:webhook-update', ['id' => 'wh_1'])
        ->expectsQuestion('Webhook URL', 'https://shop.test/webhook')
        ->expectsQuestion('Which events should this webhook listen to?', ['refund.created'])
        ->expectsQuestion('Description', '')
        ->assertSuccessful();

    Payrex::assertSent('PUT webhooks/wh_1', ['description' => '']);
});

it('keeps the current values when Enter is pressed at every prompt', function () {
    Payrex::fake(['GET webhooks/*' => [
        'url' => 'https://shop.test/webhook',
        'events' => ['refund.created', 'payment_intent.succeeded'],
        'description' => 'Orders',
    ]]);

    $command = new CommandTester(Artisan::all()['payrex:webhook-update']);
    $command->setInputs(['', '', '']);
    $command->execute(['id' => 'wh_1']);

    Payrex::assertSent('PUT webhooks/wh_1', [
        'url' => 'https://shop.test/webhook',
        'events' => ['refund.created', 'payment_intent.succeeded'],
        'description' => 'Orders',
    ]);
});
