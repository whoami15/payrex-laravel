## PayRex (legionhq/laravel-payrex)

This application takes payments with PayRex, a Philippine payment platform, through `legionhq/laravel-payrex`. Use the package's facade and typed objects; never call the PayRex API with `Http`. The `payrex-development` skill has the full workflows.

- Call `Payrex::<resource>()-><method>()`. The arguments PayRex requires come first, the optional ones are named arguments, and `params:` comes last for anything without a named argument.
- Amounts are integers in centavos: ₱999.00 is `99900`. The currency defaults to `config('payrex.currency')`, so leave it out.
- Results are readonly data objects with camelCase properties (`$paymentIntent->amountReceived`, `$paymentIntent->customerId`), and array access reads the raw field (`$paymentIntent['amount_received']`). `list()` returns one page, `paginate()` a Laravel cursor paginator and `lazy()` a `LazyCollection` over every page.
- Every failure of a call is a `PayrexException`. Catch `InvalidRequestException` to show PayRex's messages on form fields with `ValidationException::withMessages($exception->errorsByParameter() ?: ['payment' => $exception->getMessage()])`: an error about no field, such as a refused request, has no parameter. Requests that create something are never retried automatically, because PayRex has no idempotency keys.
- Fulfill an order in a listener for a webhook event (`PaymentIntentSucceeded`, `CheckoutSessionExpired`, …), never on the success page. `$event->data()` is the typed resource. A listener can run twice (a queued retry, a resend from the dashboard), so change the order in one conditional query, or under `lockForUpdate()` in a transaction, and keep `$paymentIntent->latestPaymentId`: refunds need the payment ID. The package's `payrex.webhook` route, registered when `PAYREX_WEBHOOK_SECRET` is set, verifies the signature and skips repeated deliveries.
- A model with the `HasPayrexCustomer` trait creates its PayRex customer and charges saved payment methods: `$user->createPayrexSetupIntent()`, `$user->chargeWithPayrex()`.
- In tests, `Payrex::fake()` answers every call with sample data and records it; check requests with `Payrex::assertSent()`. The facade cannot be mocked. `$this->postPayrexWebhook()` from the `InteractsWithPayrex` trait sends a signed webhook through your listeners; the route needs `PAYREX_WEBHOOK_SECRET` or `PAYREX_WEBHOOK_ENABLED=true` in the test environment.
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
