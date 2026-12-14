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

To receive webhooks, create a webhook endpoint for `https://your-app.com/payrex/webhook` (in the PayRex dashboard or with `php artisan payrex:webhook-create`) and set its secret:

```env
PAYREX_WEBHOOK_SECRET=whsk_...
```

The package registers that route itself. If your app receives no webhooks, turn it off with `PAYREX_WEBHOOK_ENABLED=false`.

Publishing the config file and the billable migration is optional:

```bash
php artisan payrex:install
```

If your app uses [Laravel Boost](https://laravel.com/docs/boost), run `php artisan boost:install` after installing the package and select `legionhq/laravel-payrex` when it asks which third-party guidelines and skills to install: your AI assistant then gets this package's guidelines and its `payrex-development` skill.

## Basic Usage

Amounts are integers in centavos: ₱999.00 is `99900`. These examples store an order's total the same way, so there is nothing to convert. If your app stores pesos, send `(int) round($order->total * 100)`.

Send the customer to a PayRex page to pay. The redirect works with Blade and Inertia:

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

return Payrex::checkout()
    ->item("Order #{$order->id}", $order->total)
    ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash])
    ->successUrl(route('checkout.success'))
    ->cancelUrl(route('checkout.cancel'))
    ->withMetadata('order_id', $order->id)
    ->redirect();
```

In your app, keep one open session per order, so a customer can't pay twice. [Checkout Sessions](https://payrexlaravel.com/guide/checkout-sessions-guide#step-1-create-a-checkout-session) has the full controller.

Create a payment intent, to take the payment on a page of your own with PayRex.js:

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntent($order->total)
    ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash, PaymentMethodType::Maya])
    ->description("Order #{$order->id}")
    ->create();
```

Email a billing statement:

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$statement = Payrex::billingStatements()->create(
    customerId: $user->ensurePayrexCustomerId(),
    description: 'February Retainer',
    paymentSettings: ['payment_methods' => [PaymentMethodType::Card, PaymentMethodType::GCash]],
);

Payrex::billingStatementLineItems()->create($statement, 'Engineering', unitPrice: 500000, quantity: 2);
Payrex::billingStatements()->update($statement, dueAt: now()->addDays(30));
Payrex::billingStatements()->finalize($statement);
Payrex::billingStatements()->send($statement);
```

Refund what is left of a payment:

```php
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Facades\Payrex;

Payrex::refunds()->full($payment, RefundReason::RequestedByCustomer);
```

Prefer direct resource methods? `Payrex::paymentIntents()->create(...)` and `Payrex::checkoutSessions()->create(...)` take required arguments first, optional ones as named arguments, and any undocumented PayRex field through `params:`.

### Requests without a response

A request that creates or changes something is never retried automatically, because PayRex has no idempotency keys. When one throws an `ApiConnectionException`, such as after a timeout, PayRex may still have processed it. Check before you send it again: for example, retrieve the payment before you repeat a refund.

### Webhooks

PayRex confirms a payment with a webhook. The package verifies its signature and dispatches a Laravel event for it, with the resource typed:

```php
use App\Models\Order;
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data();

    // One query: a repeated webhook finds the order already paid
    $updated = Order::query()
        ->whereKey($paymentIntent->metadata('order_id'))
        ->where('status', 'pending')
        ->where('total', $paymentIntent->amountReceived)
        ->update([
            'status' => 'paid',
            'payment_id' => $paymentIntent->latestPaymentId,
        ]);

    // The customer paid for an order that was canceled, or whose total changed
    if ($updated === 0 && Order::query()->where('payment_id', $paymentIntent->latestPaymentId)->doesntExist()) {
        report("Payment {$paymentIntent->latestPaymentId} matches no pending order.");
    }
});
```

PayRex copies the checkout session's `metadata` to its payment intent, which is how the listener finds the order. The package handles an event once, even when PayRex delivers it again. Put slow work, such as sending a receipt, in a listener that implements Laravel's `ShouldQueue`. When it fails, Laravel retries that listener alone.

### Saved payment methods

Save a customer's payment method once, then charge it later without the customer present.

```php
use App\Models\User;
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;

// PayRex.js saves the customer's GCash account with this setup intent
$setupIntent = $user->createPayrexSetupIntent(
    paymentMethods: [PaymentMethodType::GCash],
    usage: SetupIntentUsage::OffSession,
);

// PayRex confirms it with a webhook: keep the payment method's ID
Event::listen(function (SetupIntentSucceeded $event) {
    User::findByPayrexCustomerId($event->data()->customerId)
        ?->update(['payment_method_id' => $event->data()->paymentMethodId]);
});

// Later, charge it without the customer present
$paymentIntent = $user->chargeWithPayrex(
    99900,
    $user->payment_method_id,
    paymentMethods: [PaymentMethodType::GCash],
);
```

`PaymentIntentSucceeded` confirms the charge. PayRex sends no webhook when a charge is declined, so save the ID of `$paymentIntent` and retrieve it later: `hasFailed()` is true for a declined one.

When PayRex refuses the charge, you get its error and the customer was not charged. When the result is unknown, such as after a timeout, you get a `ChargeUnconfirmedException`: save the ID of its `paymentIntent`, and retrieve that payment intent before you charge the customer again.

This works in test mode right away. Before you go live, ask PayRex's support to enable recurring payments for your account.

`createPayrexSetupIntent()` and `createPayrexCustomerSession()` create the PayRex customer when the model has none. If two requests do this at the same time, both use the same customer.

### Testing

`Payrex::fake()` answers every call with realistic sample data, so your tests need no URLs or payloads.

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

Payrex::fake();

$this->post('/checkout')->assertRedirect();

Payrex::assertSent('POST checkout_sessions', ['line_items.0.amount' => 99900]);
```

`assertSent()` checks only the parameters you list. `assertSentExactly()` also fails when any other parameter was sent.

The fake does not apply PayRex's own rules: it accepts an amount below the minimum, or a refund larger than the payment. A client you build with `PayrexClient::make()` is not faked and sends real requests.

With the `InteractsWithPayrex` trait on your test case, `postPayrexWebhook()` delivers a signed webhook to your app:

```php
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;

$this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded)->assertOk();
```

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
