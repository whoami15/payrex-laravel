<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;

it('hydrates all properties from fixture', function () {
    $data = loadFixture('webhook/created.json');
    $webhook = WebhookEndpoint::from($data);

    expect($webhook->id)->toBe('wh_xxxxx')
        ->and($webhook->resource)->toBe('webhook')
        ->and($webhook->secretKey())->toBe('whsk_xxxxx')
        ->and($webhook->url)->toBe('https://my-ecommerce.com/send-shipments')
        ->and($webhook->events)->toBe(['payment_intent.succeeded'])
        ->and($webhook->description)->toBe('This is the webhook used for sending shipments after receiving successfully paid payments')
        ->and($webhook->livemode)->toBeFalse();
});

it('casts status to WebhookEndpointStatus enum', function () {
    expect((WebhookEndpoint::from(['id' => 'wh_1', 'resource' => 'webhook', 'status' => 'enabled']))->status)->toBe(WebhookEndpointStatus::Enabled)
        ->and((WebhookEndpoint::from(['id' => 'wh_2', 'resource' => 'webhook', 'status' => 'disabled']))->status)->toBe(WebhookEndpointStatus::Disabled);
});

it('returns null for unknown status values', function () {
    $webhook = WebhookEndpoint::from(['id' => 'wh_1', 'resource' => 'webhook', 'status' => 'nonexistent']);

    expect($webhook->status)->toBeNull();
});

it('defaults events to an empty list', function () {
    expect(WebhookEndpoint::from(['id' => 'wh_1', 'events' => null])->events)->toBe([]);
});

it('gives the signing secret only through secretKey()', function () {
    $webhook = WebhookEndpoint::from(loadFixture('webhook/created.json'));

    expect($webhook->secretKey())->toBe('whsk_xxxxx')
        ->and($webhook['secret_key'])->toBeNull()
        ->and($webhook->toArray())->not->toHaveKey('secret_key')
        ->and(json_encode($webhook))->not->toContain('whsk_xxxxx');
});

it('has no signing secret when PayRex sends none', function () {
    expect(WebhookEndpoint::from(['id' => 'wh_1'])->secretKey())->toBeNull();
});

it('leaves out nothing but the secret from its array and JSON', function () {
    $endpoint = WebhookEndpoint::from(['id' => 'wh_1', 'url' => 'https://shop.test', 'secret_key' => 'whsk_1']);

    expect($endpoint->toArray())->toBe(['id' => 'wh_1', 'url' => 'https://shop.test'])
        ->and($endpoint->toJson(JSON_UNESCAPED_SLASHES))->toBe('{"id":"wh_1","url":"https://shop.test"}');
});
