<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use Symfony\Component\Console\Tester\CommandTester;

it('deletes a webhook endpoint after confirmation', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::sequence()
            ->push(loadFixture('webhook/created.json'))
            ->push(loadFixture('webhook/deleted.json')),
    ]);

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_xxxxx'])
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
        ->expectsConfirmation('Are you sure you want to delete this webhook endpoint?', 'yes')
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint deleted successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx'
        && $request->method() === 'DELETE'
    );
});

it('cancels webhook deletion when not confirmed', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::response(loadFixture('webhook/created.json')),
    ]);

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_xxxxx'])
        ->expectsConfirmation('Are you sure you want to delete this webhook endpoint?', 'no')
        ->assertFailed()
        ->expectsOutputToContain('Deletion cancelled. To delete without being asked, pass --force.');

    Http::assertNotSent(fn ($request) => $request->method() === 'DELETE');
});

it('deletes a webhook endpoint without asking when --force is passed', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::sequence()
            ->push(loadFixture('webhook/created.json'))
            ->push(loadFixture('webhook/deleted.json')),
    ]);

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_xxxxx', '--force' => true])
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint deleted successfully.');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/webhooks/wh_xxxxx'
        && $request->method() === 'DELETE'
    );
});

it('displays error message when webhook not found', function () {
    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_nonexistent' => Http::response(loadFixture('errors/resource_not_found.json'), 404),
    ]);

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_nonexistent'])
        ->assertFailed()
        ->expectsOutputToContain('Payment intent with id pi_doesnotexist does not exist. Provide a valid payment intent id.');
});

it('handles unknown webhook status gracefully', function () {
    $fixture = loadFixture('webhook/created.json');
    $fixture['status'] = 'unknown_status';

    Http::fake([
        'https://api.payrexhq.com/webhooks/wh_xxxxx' => Http::sequence()
            ->push($fixture)
            ->push(loadFixture('webhook/deleted.json')),
    ]);

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_xxxxx'])
        ->expectsConfirmation('Are you sure you want to delete this webhook endpoint?', 'yes')
        ->assertSuccessful()
        ->expectsOutputToContain('Webhook endpoint deleted successfully.');
});

it('asks which endpoint to delete when no ID is given', function () {
    Payrex::fake(['GET webhooks' => [
        ['id' => 'wh_shop', 'url' => 'https://shop.test/payrex/webhook', 'status' => 'enabled'],
        ['id' => 'wh_old', 'url' => 'https://old.test/payrex/webhook', 'status' => 'disabled'],
    ]]);

    $this->artisan('payrex:webhook-delete', ['--force' => true])
        ->expectsSearch(
            question: 'Which webhook endpoint do you want to delete?',
            answer: 'wh_old',
            search: 'disabled',
            answers: ['wh_old' => 'wh_old — https://old.test/payrex/webhook (disabled)'],
        )
        ->assertSuccessful();

    Payrex::assertSent('DELETE webhooks/wh_old');
});

it('fails fast before calling the PayRex API when non-interactive without --force or missing ID', function () {
    Payrex::fake();

    $this->artisan('payrex:webhook-delete', ['id' => 'wh_1', '--no-interaction' => true])
        ->assertFailed()
        ->expectsOutputToContain('--force');

    $this->artisan('payrex:webhook-delete', ['--force' => true, '--no-interaction' => true])
        ->assertFailed()
        ->expectsOutputToContain('webhook endpoint ID');

    Payrex::assertNothingSent();
});

it('keeps the endpoint when Enter is pressed at the confirmation', function () {
    Payrex::fake();

    $command = new CommandTester(Artisan::all()['payrex:webhook-delete']);
    $command->setInputs(['']);
    $command->execute(['id' => 'wh_1']);

    expect($command->getDisplay())->toContain('Are you sure you want to delete this webhook endpoint?');
    Payrex::assertNotSent('DELETE webhooks/*');
});
