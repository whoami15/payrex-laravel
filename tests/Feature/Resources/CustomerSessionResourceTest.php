<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\CustomerSessionComponent;
use LegionHQ\LaravelPayrex\PayrexClient;

it('creates a customer session with component settings', function () {
    Http::fake(['https://api.payrexhq.com/customer_sessions' => Http::response(loadFixture('customer_session/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $session = $client->customerSessions()->create(
        customerId: 'cus_xxxxx',
        paymentIntentId: 'pi_xxxxx',
        components: ['payment_element' => [
            'payment_method_save' => 'enabled',
            'payment_method_remove' => 'enabled',
            'payment_method_redisplay' => 'enabled',
        ]],
    );

    $enabled = array_values(array_filter(
        $session->components,
        fn (CustomerSessionComponent $component) => $component->value === 'enabled',
    ));

    expect($session)->toBeInstanceOf(CustomerSession::class)
        ->and($session->id)->toBe('cus_s_xxxxx')
        ->and($session->customerId)->toBe('cus_xxxxx')
        ->and($session->clientSecret)->toBe('cus_s_xxxxx_secret_xxxxx')
        ->and($session->expired)->toBeFalse()
        ->and($session->expiredAt?->getTimestamp())->toBe(1794646027)
        ->and($session->components)->toHaveCount(4)
        ->and($session->components[0])->toBeInstanceOf(CustomerSessionComponent::class)
        ->and($enabled)->toHaveCount(3);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customer_sessions'
        && $request->method() === 'POST'
        && $request['customer_id'] === 'cus_xxxxx'
        && $request['components']['payment_element']['payment_method_save'] === 'enabled'
        && str_contains($request->body(), 'components%5Bpayment_element%5D%5Bpayment_method_save%5D=enabled'));
});

it('retrieves a customer session', function () {
    Http::fake(['https://api.payrexhq.com/customer_sessions/cus_s_xxxxx' => Http::response(loadFixture('customer_session/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');

    expect($client->customerSessions()->retrieve('cus_s_xxxxx')->id)->toBe('cus_s_xxxxx');

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/customer_sessions/cus_s_xxxxx'
        && $request->method() === 'GET');
});
