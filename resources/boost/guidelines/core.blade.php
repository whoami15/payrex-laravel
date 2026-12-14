## PayRex (legionhq/laravel-payrex)

This application takes payments with PayRex, a Philippine payment platform, through `legionhq/laravel-payrex`. Use the package's facade and typed objects; never call the PayRex API with `Http`. The `payrex-development` skill has the full workflows.

- Call `Payrex::<resource>()-><method>()`, or use fluent builders `Payrex::checkout()` and `Payrex::paymentIntent($amount)` (both extend `PaymentBuilder` and support `Conditionable` `->when()`, while `PayrexClient` supports `Macroable`). Required arguments come first, optional ones are named arguments (all 11 resources accept typed DTOs for both self-targeting and cross-resource IDs alongside strings, plus value objects like `BillingDetails::make()`, `PaymentMethodOptions::make()`, and `PaymentSettings::make()`), and `params:` comes last for anything without a named argument.
- Amounts are integers in centavos: ₱999.00 is `99900`. Convert safely with `Payrex::toCentavos(999.00)`, `Payrex::toMajor(99900)`, and `Payrex::toDecimal(99900)`, and format display strings with `$payment->formattedAmount()` or `Payrex::formatAmount(99900)` (customizable via `Payrex::formatAmountUsing()`). The currency defaults to `config('payrex.currency')`, so leave it out. Use `Payrex::publicKey()`, `Payrex::isLiveMode()`, `Payrex::isTestMode()`, and `@payrexScripts` (supporting optional HTML attributes such as a CSP nonce) in Blade instead of reading config keys or hardcoding PayRex.js script tags.
- Results are readonly data objects with camelCase properties (`$paymentIntent->amountReceived`, `$paymentIntent->customerId`), typed nested details (`$payment->card()`, `$payment->qrph()`, `$payment->pageSessionCustomFields()`, `$payment->pageSessionLineItems()`), domain predicates (`$paymentIntent->isSucceeded()`, `$paymentIntent->canBeCaptured()`, `$payment->isFullyRefunded()`, `$payment->isPartiallyRefunded()`, `$payment->isRefundable()`, `$billingStatement->canBeVoided()`, `$billingStatement->redirect()`), and array access for raw fields (`$paymentIntent['amount_received']`). `WebhookEndpoint` redacts `secret_key` from `toArray()` and JSON serialization automatically. `list()` returns one page, `paginate()` a Laravel cursor paginator and `lazy()` a `LazyCollection` over every page.
- Every failure of a call is a `PayrexException` (including `InvalidStateException` when capturing a zero-capturable intent or fully refunding a payment with zero refundable balance). Catch `InvalidRequestException` to show PayRex's messages on form fields with `ValidationException::withMessages($exception->errorsByParameter() ?: ['payment' => $exception->getMessage()])`: an error about no field, such as a refused request, has no parameter. Requests that create something are never retried automatically, because PayRex has no idempotency keys.
- Fulfill an order in a listener for a webhook event (`PaymentIntentSucceeded`, `CheckoutSessionExpired`, …), never on the success page. `$event->data()` is the typed resource. A listener can run twice (a queued retry, a resend from the dashboard), so change the order in one conditional query, or under `lockForUpdate()` in a transaction, and keep `$paymentIntent->latestPaymentId`: refunds need the payment ID. The package's `payrex.webhook` route, auto-enabled once any webhook secret is configured, verifies the signature and skips repeated deliveries; in queued mode `ProcessWebhook` serializes concurrent runs with an atomic execution lock and dispatches `WebhookFailed` on terminal failure.
- A model with the `HasPayrexCustomer` trait creates its PayRex customer, starts fluent checkouts or payment intents (`$user->payrexCheckout()`, `$user->payrexPaymentIntent($amount)`), scopes tenant clients via `$user->withPayrexClient()`, and charges saved payment methods: `$user->createPayrexSetupIntent()`, `$user->chargeWithPayrex($amount, $method)` (passing a `PaymentMethod` DTO automatically forwards its type).
- In tests, `Payrex::fake()` answers every PayRex API endpoint with realistic sample data (generating unique IDs per create) and records it; check state with `Payrex::isFake()` and verify requests with `Payrex::assertSent()`, `Payrex::assertSentTimes()`, and `Payrex::assertSentWithSecretKey()`. The facade cannot be mocked. `$this->postPayrexWebhook()` from the `InteractsWithPayrex` trait signs and delivers a webhook through your listeners, auto-registering the `payrex.webhook` route on the fly even if no webhook secret was configured at boot.
- Manage webhook endpoints with `php artisan payrex:webhook-create`, `-list`, `-update`, `-toggle` and `-delete`; `payrex:webhook-test` dispatches a sample event to your listeners; `--data=metadata.order_id=1042` (repeatable) sets the fields they read.

@verbatim
```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$session = Payrex::checkoutSessions()->create(
    lineItems: [['name' => 'Pro Plan', 'amount' => 99900, 'quantity' => 1]],
    successUrl: route('checkout.success'),
    cancelUrl: route('checkout.cancel'),
    paymentMethods: ['card', 'gcash', 'maya'],
    metadata: ['order_id' => $order->id],
);

return $session->redirect();
```

```php
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data();

    // One query: a repeated delivery finds the order already paid and changes nothing
    Order::query()
        ->whereKey($paymentIntent->metadata['order_id'] ?? null)
        ->where('status', 'pending')
        ->where('total', $paymentIntent->amountReceived)
        ->update(['status' => 'paid', 'payment_id' => $paymentIntent->latestPaymentId]);
});
```

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

it('starts a checkout', function () {
    Payrex::fake();

    $this->post('/checkout')->assertRedirect();

    Payrex::assertSent('POST checkout_sessions', ['line_items.0.amount' => 99900]);
});
```
@endverbatim
