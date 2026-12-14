<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\RefundCreated;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use Symfony\Component\Console\Tester\CommandTester;

it('creates a webhook endpoint', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks' => Http::response(loadFixture('webhook/created.json')),
    ]);

    $this->artisan('payrex:webhook-create')
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/send-shipments')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded'])
        ->expectsQuestion('Description', 'This is the webhook used for sending shipments after receiving successfully paid payments')
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint created successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks'
        && $request->method() === 'POST'
    );
});

it('creates a webhook endpoint without description', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks' => Http::response(loadFixture('webhook/created.json')),
    ]);

    $this->artisan('payrex:webhook-create')
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/send-shipments')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded'])
        ->expectsQuestion('Description', '')
        ->assertSuccessful();

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks'
        && $request->method() === 'POST'
    );
});

it('displays the secret key after creation', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks' => Http::response(loadFixture('webhook/created.json')),
    ]);

    $this->artisan('payrex:webhook-create')
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/send-shipments')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded'])
        ->expectsQuestion('Description', '')
        ->expectsPromptsTable(
            headers: ['Field', 'Value'],
            rows: [
                ['ID', 'wh_xxxxx'],
                ['URL', 'https://my-ecommerce.com/send-shipments'],
                ['Status', 'enabled'],
                ['Events', 'payment_intent.succeeded'],
                ['Description', 'This is the webhook used for sending shipments after receiving successfully paid payments'],
                ['Secret Key', 'whsk_xxxxx'],
                ['Created At', date('Y-m-d H:i:s', 1706056262)],
            ],
        )
        ->assertSuccessful();
});

it('displays error message on API failure', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks' => Http::response(loadFixture('errors/authentication.json'), 401),
    ]);

    $this->artisan('payrex:webhook-create')
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/send-shipments')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded'])
        ->expectsQuestion('Description', '')
        ->assertFailed()
        ->expectsOutputToContain('Provide a valid API key.');
});

it('handles unknown webhook status gracefully', function () {
    $fixture = loadFixture('webhook/created.json');
    $fixture['status'] = 'unknown_status';

    Http::fake([
        'https://api.payrexhq.com/webhooks' => Http::response($fixture),
    ]);

    $this->artisan('payrex:webhook-create')
        ->expectsQuestion('Webhook URL', 'https://my-ecommerce.com/send-shipments')
        ->expectsQuestion('Which events should this webhook listen to?', ['payment_intent.succeeded'])
        ->expectsQuestion('Description', '')
        ->assertSuccessful();
});

it('creates a webhook endpoint from options without asking questions', function () {
    $fake = Payrex::fake();

    $this->artisan('payrex:webhook-create', [
        '--url' => 'https://shop.test/payrex/webhook',
        '--events' => ['payment_intent.succeeded,refund.created', 'payment.refunded'],
        '--description' => 'Production',
    ])->assertSuccessful();

    expect($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('POST', 'webhooks'))->toBeTrue()
        ->and($fake->recorded()[0]->params)->toBe([
            'url' => 'https://shop.test/payrex/webhook',
            'events' => ['payment_intent.succeeded', 'refund.created', 'payment.refunded'],
            'description' => 'Production',
        ]);
});

it('prints the .env line for the new endpoint secret', function () {
    Payrex::fake(['POST webhooks' => ['secret_key' => 'whsk_new_endpoint']]);

    $this->artisan('payrex:webhook-create', [
        '--url' => 'https://shop.test/payrex/webhook',
        '--events' => ['payment_intent.succeeded'],
    ])
        ->expectsOutputToContain('Add this line to your .env file')
        ->expectsOutputToContain('PAYREX_WEBHOOK_SECRET=whsk_new_endpoint')
        ->assertSuccessful();
});

it('prints no .env line when PayRex sends no secret', function () {
    Payrex::fake(['POST webhooks' => ['secret_key' => null]]);

    $this->artisan('payrex:webhook-create', [
        '--url' => 'https://shop.test/payrex/webhook',
        '--events' => ['payment_intent.succeeded'],
    ])
        ->doesntExpectOutputToContain('PAYREX_WEBHOOK_SECRET=')
        ->assertSuccessful();
});

it('requires events when the URL is given as an option', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-create', ['--url' => 'https://shop.test/payrex/webhook'])
        ->assertFailed()
        ->expectsOutputToContain('Pass at least one --events option together with --url.');

    Payrex::assertNothingSent();
});

it('starts the event selection with the events the application has listeners for', function () {
    Payrex::fake();
    Event::listen(PaymentIntentSucceeded::class, fn () => null);
    Event::listen(RefundCreated::class, fn () => null);
    Event::listen('*', fn () => null);

    $tester = new CommandTester($this->app[Kernel::class]->all()['payrex:webhook-create']);
    $tester->setInputs(['https://shop.test/payrex/webhook', '', '']);

    expect($tester->execute([]))->toBe(0);

    Payrex::assertSent('POST webhooks', ['events' => ['payment_intent.succeeded', 'refund.created']]);
});

it('starts the event selection empty when the application only listens to every webhook', function () {
    Payrex::fake();
    Event::listen(WebhookReceived::class, fn () => null);

    $tester = new CommandTester($this->app[Kernel::class]->all()['payrex:webhook-create']);
    $tester->setInputs(['https://shop.test/payrex/webhook', '', 'refund.created', 'Shop']);

    expect($tester->execute([]))->toBe(0);

    Payrex::assertSent('POST webhooks', ['events' => ['refund.created'], 'description' => 'Shop']);
});

it('refuses a URL that is not HTTPS', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-create', [
        '--url' => 'http://insecure.test/webhook',
        '--events' => ['payment_intent.succeeded'],
    ])->assertFailed()->expectsOutputToContain('HTTPS');

    Payrex::assertNothingSent();
});

it('refuses an --events option without an event type', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-create', ['--events' => [',,']])
        ->assertFailed()
        ->expectsOutputToContain('at least one event type');

    Payrex::assertNothingSent();
});

it('omits the Secret Key row when PayRex returns an empty secret_key string', function () {
    Payrex::fake(['POST webhooks' => ['secret_key' => '']]);

    $this->artisan('payrex:webhook-create', [
        '--url' => 'https://shop.test/payrex/webhook',
        '--events' => ['payment_intent.succeeded'],
    ])
        ->doesntExpectOutputToContain('Secret Key')
        ->doesntExpectOutputToContain('PAYREX_WEBHOOK_SECRET=')
        ->assertSuccessful();
});

it('refuses a blank URL option', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-create', ['--url' => ' ', '--events' => ['payment_intent.succeeded']])
        ->assertFailed()
        ->expectsOutputToContain('The --url option cannot be empty.');

    Payrex::assertNothingSent();
});

it('trims and combines the events and URL given as options', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-create', [
        '--url' => ' https://shop.test/webhook ',
        '--events' => ['payment_intent.succeeded, refund.created', 'refund.created'],
    ])->assertSuccessful();

    Payrex::assertSentExactly('POST webhooks', [
        'url' => 'https://shop.test/webhook',
        'events' => ['payment_intent.succeeded', 'refund.created'],
    ]);
});

it('keeps an event this package does not know selectable', function () {
    Payrex::fake();

    $choices = collect(WebhookEventType::cases())
        ->mapWithKeys(fn (WebhookEventType $type): array => [$type->value => Str::headline(Str::before($type->value, '.')).' — '.Str::after($type->value, '.')])
        ->put('future.event', 'future.event')
        ->all();

    $this->artisan('payrex:webhook-create', ['--events' => ['future.event']])
        ->expectsQuestion('Webhook URL', 'https://shop.test/webhook')
        ->expectsChoice('Which events should this webhook listen to?', ['future.event'], $choices)
        ->expectsQuestion('Description', '')
        ->assertSuccessful();

    Payrex::assertSent('POST webhooks', ['events' => ['future.event']]);
});

it('says which options a non-interactive run needs', function () {
    $this->artisan('payrex:webhook-create', ['--no-interaction' => true])
        ->assertFailed()
        ->expectsOutputToContain('Pass --url and at least one --events option');
});
