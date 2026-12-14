<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

beforeEach(function () {
    Payrex::fake(['POST checkout_sessions' => ['url' => 'https://checkout.payrexhq.com/c/cs_1']]);

    Route::post('/checkout', fn () => Payrex::checkoutSessions()->create(
        lineItems: [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        successUrl: 'https://shop.test/ok',
        cancelUrl: 'https://shop.test/cancel',
    )->redirect());
});

it('redirects a regular request to the checkout page', function () {
    $this->post('/checkout')
        ->assertStatus(303)
        ->assertRedirect('https://checkout.payrexhq.com/c/cs_1');
});

it('sends an Inertia visit to the checkout page with a full page visit', function () {
    $this->post('/checkout', [], ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', 'https://checkout.payrexhq.com/c/cs_1');
});

it('refuses to redirect to a checkout session without a URL', function () {
    CheckoutSession::from(['id' => 'cs_1', 'resource' => 'checkout_session'])->redirect();
})->throws(LogicException::class, 'Checkout session [cs_1] has no URL to redirect to.');

it('keeps the URL it redirects to', function () {
    expect((new PayrexRedirect('https://checkout.payrexhq.com/c/cs_1'))->url)->toBe('https://checkout.payrexhq.com/c/cs_1');
});

it('rejects invalid, non-http, CRLF, hostless, or whitespace-containing redirect URLs', function (string $url) {
    new PayrexRedirect($url);
})->with([
    'javascript scheme' => 'javascript:alert(1)',
    'javascript scheme with a host' => 'javascript://checkout.payrexhq.com/%0aalert(1)',
    'ftp scheme' => 'ftp://checkout.payrexhq.com/c/cs_1',
    'CRLF header injection' => "https://checkout.payrexhq.com/c/1\r\nX-Injected: 1",
    'https without host' => 'https://',
    'http without host' => 'http://',
    'trailing whitespace' => 'https://checkout.payrexhq.com/c/cs_1 ',
    'embedded whitespace' => 'https://checkout.payrexhq.com/c/cs 1',
])->throws(InvalidArgumentException::class);
