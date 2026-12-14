# Webhooks

Each webhook is a Laravel event: `PaymentIntentSucceeded`, `PaymentIntentAmountCapturable`, `CheckoutSessionExpired`, `SetupIntentSucceeded`, `RefundCreated`, `RefundUpdated`, `PaymentRefunded`, `PayoutCreated`, `PayoutDeposited`, `CashBalanceFundsAvailable`, the `BillingStatement…` and `BillingStatementLineItem…` events, and `WebhookReceived` for every delivery. All are in `LegionHQ\LaravelPayrex\Events`.

```php
use App\Models\Order;
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data(); // PaymentIntent

    // One query: a repeated delivery finds the order already paid and changes nothing
    $updated = Order::query()
        ->whereKey($paymentIntent->metadata('order_id'))
        ->where('status', 'pending')
        ->where('total', $paymentIntent->amountReceived)
        ->update(['status' => 'paid', 'payment_id' => $paymentIntent->latestPaymentId]);

    // The customer paid for an order that was canceled, or whose total changed
    if ($updated === 0 && Order::query()->where('payment_id', $paymentIntent->latestPaymentId)->doesntExist()) {
        report("Payment {$paymentIntent->latestPaymentId} matches no pending order.");
    }
});
```

Keep `$paymentIntent->latestPaymentId` on the order: a refund needs the payment's ID.

## Listeners

- A queued retry or a repeated delivery can run a listener twice, even at the same moment. Change the order in one conditional query, as above, or read it with `lockForUpdate()` inside `DB::transaction()` and send mail only after the transaction. Never check the status and then update in two steps.
- A listener that throws makes PayRex send the webhook again, for up to 3 days, and every listener of the event runs again. Put slow work, such as an email, in a listener that implements `ShouldQueue`: Laravel retries it alone, and keeps it in `failed_jobs` when it fails for good. Run it again with `php artisan queue:retry`. Resending the event from the PayRex dashboard does nothing for 4 days, because the event was handled.
- `$event->id()`, `$event->eventType()`, `$event->isLiveMode()`, `$event->createdAt()` and `$event->previousAttributes()` read the envelope.
- `WebhookProcessed` is dispatched when the listeners have finished, and `WebhookFailed`, with `$payload` and `$exception`, when one throws. An exception in a queued listener goes to its own `failed()` method instead.

## Route and Commands

- The route `payrex.webhook` (path `payrex/webhook`) is on unless `PAYREX_WEBHOOK_ENABLED=false`. Without `PAYREX_WEBHOOK_SECRET` it answers PayRex with a 500 and reports why. It is outside the `web` group, so CSRF does not apply. It checks the signature and handles each event ID once. In production, set `PAYREX_WEBHOOK_CACHE_STORE` to a store that all servers share and `cache:clear` does not empty.
- To replace a webhook secret, configure the old and the new one, separated by a comma. Both work until you remove the old one.
- `php artisan payrex:webhook-create` registers the endpoint with PayRex and prints the `PAYREX_WEBHOOK_SECRET=` line. `payrex:webhook-list` lists the endpoints. Change, disable or delete one with `Payrex::webhooks()` or in the PayRex dashboard.
- `php artisan payrex:webhook-test payment_intent.succeeded --data=metadata.order_id=1042 --data=amount=99900` dispatches a sample event to the listeners. Set the fields they read to those of a real order.

## A Webhook Controller of Your Own

- `Payrex::constructEvent($request->getContent(), (string) $request->header('Payrex-Signature'))` verifies a payload and returns the typed event. `Payrex::dispatchWebhook($event)` then dispatches `WebhookReceived` and the typed event.
- It throws `WebhookVerificationException` for a bad signature (answer with 403) and `MissingWebhookSecretException`, which is not a `PayrexException`, when no secret is configured.
- Unlike the package's route, it handles a repeated delivery again, and dispatches neither `WebhookProcessed` nor `WebhookFailed`.
- Set `PAYREX_WEBHOOK_ENABLED=false`, so that the package's route does not answer as well.
- Put the route outside the `web` group: in `routes/webhooks.php`, loaded with `->group(base_path('routes/webhooks.php'))` in the `then:` closure of `withRouting()` in `bootstrap/app.php`. One that has to stay in `routes/web.php` needs `withoutMiddleware(PreventRequestForgery::class)` on Laravel 13 (`ValidateCsrfToken` on Laravel 12).
