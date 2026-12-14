# PayRex for Laravel

[![Latest Version on Packagist](https://img.shields.io/packagist/v/legionhq/laravel-payrex.svg?style=flat-square)](https://packagist.org/packages/legionhq/laravel-payrex)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/whoami15/payrex-laravel/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/whoami15/payrex-laravel/actions?query=workflow%3Arun-tests+branch%3Amain)
[![PHPStan](https://img.shields.io/github/actions/workflow/status/whoami15/payrex-laravel/phpstan.yml?branch=main&label=static%20analysis&style=flat-square)](https://github.com/whoami15/payrex-laravel/actions?query=workflow%3Aphpstan+branch%3Amain)
[![Code Coverage](https://codecov.io/gh/whoami15/payrex-laravel/branch/main/graph/badge.svg)](https://codecov.io/gh/whoami15/payrex-laravel)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/whoami15/payrex-laravel/code-style.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/whoami15/payrex-laravel/actions?query=workflow%3A"Code+style"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/legionhq/laravel-payrex.svg?style=flat-square)](https://packagist.org/packages/legionhq/laravel-payrex)

Unofficial Laravel package for the [PayRex](https://payrex.com) payment platform. Accept payments with credit and debit cards, GCash, Maya, BillEase, QR Ph and more.

## Documentation

You'll find full documentation on the [docs site](https://payrexlaravel.com).

## Basic Usage

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

// Create a payment intent
$paymentIntent = Payrex::paymentIntents()->create(
    amount: 10000, // ₱100.00 in centavos
    paymentMethods: [PaymentMethodType::Card, PaymentMethodType::GCash, PaymentMethodType::Maya],
    description: 'Order #1234',
);

// Create a checkout session
$session = Payrex::checkoutSessions()->create(
    lineItems: [
        ['name' => 'Premium Plan', 'amount' => 99900, 'quantity' => 1],
    ],
    successUrl: route('checkout.success'),
    cancelUrl: route('checkout.cancel'),
    paymentMethods: [PaymentMethodType::Card, PaymentMethodType::GCash],
    metadata: ['order_id' => $order->id],
);

// Send the customer to the checkout page (works with Inertia too)
return $session->redirect();
```

Required arguments come first, and a call without one fails before it reaches PayRex. A parameter the package has no argument for yet goes in `params:`, the last argument.

### Webhooks

PayRex confirms a payment with a webhook. The package verifies its signature and dispatches a Laravel event for it, with the resource typed:

```php
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data();

    Order::find($paymentIntent->metadata['order_id'] ?? null)?->markAsPaid($paymentIntent->amountReceived);
});
```

PayRex copies the checkout session's `metadata` to its payment intent, which is how the listener finds the order. A redelivered event is acknowledged without running your listeners again.

### Saved payment methods

Save a customer's payment method once, then charge it later without the customer present.

```php
// Ask the customer to save a payment method
$setupIntent = $user->createPayrexSetupIntent(usage: SetupIntentUsage::OffSession);

// Later, charge a saved method (pm_…) without the customer present
$paymentIntent = $user->chargeWithPayrex(99900, 'pm_xxxxx');
```

`createPayrexSetupIntent()` and `createPayrexCustomerSession()` create the PayRex customer when the model has none. If your page starts both at once, call `$user->ensurePayrexCustomerId()` when the page loads, so the two calls don't each create a customer.

### Testing

`Payrex::fake()` answers every call with realistic sample data, so your tests need no URLs or payloads.

```php
Payrex::fake();

$this->post('/checkout')->assertRedirect();

Payrex::assertSent('POST checkout_sessions', ['line_items.0.amount' => 99900]);
```

`assertSent()` checks only the parameters you list. `assertSentExactly()` also fails when any other parameter was sent.

With the `InteractsWithPayrex` trait on your test case, `postPayrexWebhook()` delivers a signed webhook to your app:

```php
$this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();
```

## Installation

Requires PHP 8.3+ and Laravel 12.25+ or 13.

You can install the package via composer:

```bash
composer require legionhq/laravel-payrex
```

Add your API keys to `.env`:

```env
PAYREX_PUBLIC_KEY=pk_test_...
PAYREX_SECRET_KEY=sk_test_...
```

To receive webhooks, create a webhook endpoint (in the PayRex dashboard or with `php artisan payrex:webhook-create`) and set its secret. The built-in route at `POST /payrex/webhook` is registered once the secret is set:

```env
PAYREX_WEBHOOK_SECRET=whsk_...
```

Publishing the config file is optional:

```bash
php artisan vendor:publish --tag="payrex-config"
```

If your app uses [Laravel Boost](https://laravel.com/docs/boost), run `php artisan boost:install` after installing the package and select `legionhq/laravel-payrex` when it asks which third-party guidelines and skills to install: your AI assistant then gets this package's guidelines and its `payrex-development` skill.

## Running the package tests

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](SECURITY.md) on how to report security vulnerabilities.

## Credits

- [Daryl Legion](https://github.com/whoami15)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
