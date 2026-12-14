---
name: payrex-development
description: Build payments with PayRex through legionhq/laravel-payrex. Use when adding or changing checkout sessions, payment intents for PayRex Elements, saved card, GCash or Maya payment methods, refunds, hold-then-capture, billing statements, PayRex webhook listeners, a PayRex account per tenant, PayRex error handling, or tests that use Payrex::fake().
---

# PayRex Development

`legionhq/laravel-payrex` wraps the PayRex API (a Philippine payment platform) in a facade, typed data objects, Laravel events for webhooks and a fake for tests. Full documentation: https://payrexlaravel.com

## Rules

- Go through `Payrex::<resource>()-><method>()` or the `HasPayrexCustomer` trait. Never call `api.payrexhq.com` with `Http`, and never build a feature on `Payrex::request()` when a resource method exists.
- Arguments PayRex requires come first and can be passed by position; pass everything else by name. `params:` is always last and only carries parameters that have no named argument.
- Amounts are integers in centavos: ₱999.00 is `99900`. Leave `currency` out; the configured default (PHP) fills it.
- Enum arguments accept the enum case or its string value: `RefundReason::RequestedByCustomer` or `'requested_by_customer'`.
- Data objects are readonly. Read typed camelCase properties (`$paymentIntent->amountReceived`); array access gives the raw field (`$paymentIntent['amount_received']`). A related resource has an object property and an ID property: `customer` and `customerId`.
- Requests that create or change something are never retried, because PayRex has no idempotency keys. After an `ApiConnectionException` on such a request, check before sending it again.
- Fulfil orders from webhook listeners, never on the success page: the customer may close the tab before the redirect.
- Keep the secret key in `PAYREX_SECRET_KEY` and the webhook secret (`whsk_…`) in `PAYREX_WEBHOOK_SECRET`. The public key (`PAYREX_PUBLIC_KEY`) is the only one the browser may see.

## Hosted Checkout

`redirect()` sends the customer to PayRex's checkout page: a 303 redirect, or a 409 with `X-Inertia-Location` for an Inertia visit.

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$session = Payrex::checkoutSessions()->create(
    lineItems: [
        ['name' => 'Pro Plan', 'amount' => 99900, 'quantity' => 1],
    ],
    successUrl: route('checkout.success'),
    cancelUrl: route('checkout.cancel'),
    paymentMethods: ['card', 'gcash', 'maya'],
    metadata: ['order_id' => (string) $order->id],
);

$order->update(['payrex_checkout_session_id' => $session->id]);

return $session->redirect();
```

PayRex copies the session's `metadata` to its payment intent, so the `PaymentIntentSucceeded` listener below finds the order. An unpaid session sends `CheckoutSessionExpired`; `Payrex::checkoutSessions()->expire($id)` ends one early.

## Payment Form on Your Page (Elements)

Create a payment intent and give its client secret to PayRex.js. Never send the secret key to the browser.

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntents()->create(
    $order->total,
    paymentMethods: ['card', 'gcash', 'maya'],
    description: "Order {$order->id}",
    metadata: ['order_id' => (string) $order->id],
);

$order->update(['payrex_payment_intent_id' => $paymentIntent->id]);

return ['client_secret' => $paymentIntent->clientSecret];
```

When PayRex.js returns to your page with `payment_intent_client_secret` in the URL, read the intent with `Payrex::paymentIntents()->retrieveByClientSecret($request->string('payment_intent_client_secret')->value())`. It throws `InvalidClientSecretException` for a secret that is malformed or does not match.

## Webhooks

Each webhook is a Laravel event: `PaymentIntentSucceeded`, `PaymentIntentAmountCapturable`, `CheckoutSessionExpired`, `SetupIntentSucceeded`, `RefundCreated`, `RefundUpdated`, `PaymentRefunded`, `PayoutCreated`, `PayoutDeposited`, `CashBalanceFundsAvailable`, the `BillingStatement…` and `BillingStatementLineItem…` events, and `WebhookReceived` for every delivery. All are in `LegionHQ\LaravelPayrex\Events`.

```php
use App\Models\Order;
use Illuminate\Support\Facades\Event;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;

Event::listen(function (PaymentIntentSucceeded $event) {
    $paymentIntent = $event->data(); // PaymentIntent

    // One query: a repeated delivery finds the order already paid and changes nothing
    Order::query()
        ->whereKey($paymentIntent->metadata['order_id'] ?? null)
        ->where('status', 'pending')
        ->where('total', $paymentIntent->amountReceived)
        ->update(['status' => 'paid', 'payment_id' => $paymentIntent->latestPaymentId]);
});
```

- The route `payrex.webhook` (path `payrex/webhook`) is registered when `PAYREX_WEBHOOK_SECRET` is set. It is outside the `web` group, so CSRF does not apply. It checks the signature and runs each event ID once. A route of your own in `routes/web.php` needs `withoutMiddleware(ValidateCsrfToken::class)`.
- A queued retry or a resend from the dashboard can run a listener twice, even at the same moment. Change the order in one conditional query, as above, or read it with `lockForUpdate()` inside `DB::transaction()` and send mail only after the transaction. Never check the status and then update in two steps.
- `$event->id()`, `$event->eventType()`, `$event->isLiveMode()`, `$event->createdAt()` and `$event->previousAttributes()` read the envelope.
- A listener that throws makes PayRex send the webhook again, for up to 3 days. A listener that implements `ShouldQueue` runs on the queue, and PayRex counts the delivery as done once the job is queued, so let the queue retry it.
- `php artisan payrex:webhook-create` registers the endpoint with PayRex and prints the `PAYREX_WEBHOOK_SECRET=` line. `php artisan payrex:webhook-test payment_intent.succeeded --data=metadata.order_id=1042 --data=amount=99900` dispatches a sample event to the listeners, with the fields they read set to a real order's (`--data` once per field; dot paths for nested fields).
- In your own controller, `Payrex::constructEvent($request->getContent(), (string) $request->header('Payrex-Signature'))` verifies a payload and returns the typed event, and `PayrexEvent::dispatchWebhook($event->payload)` runs your listeners. It throws `WebhookVerificationException` for a bad signature, which you answer with a 403, and also when `PAYREX_WEBHOOK_SECRET` is empty: when every delivery gets a 403, check the secret. Unlike the built-in route, it does not skip repeated deliveries.

## Customers and Saved Payment Methods

Add `HasPayrexCustomer` to the model and publish its column with `php artisan vendor:publish --tag="payrex-migrations"`. The trait passes the model's customer ID to every call.

```php
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

class User extends Authenticatable
{
    use HasPayrexCustomer;
}
```

```php
// Save a method once; PayRex.js completes the setup intent with its client secret
$setupIntent = $user->createPayrexSetupIntent(
    paymentMethods: ['gcash', 'maya'],
    usage: 'off_session',
);

// Charge it later without the customer present
$paymentIntent = $user->chargeWithPayrex(
    99900,
    $user->payment_method_id,
    description: 'Pro Plan, December',
);
```

- Keep the saved method from `SetupIntentSucceeded`: `User::findByPayrexCustomerId($event->data()->customerId)?->update(['payment_method_id' => $event->data()->paymentMethodId])`.
- `chargeWithPayrex()` cancels the intent it created when PayRex refuses the method, then throws. The charge is confirmed by `PaymentIntentSucceeded`.
- `$user->ensurePayrexCustomerId()` returns the customer ID and creates the customer only when the model has none. `$user->payrexPaymentMethods()` lists saved methods; `$user->deletePayrexPaymentMethod($id)` removes one.

## Refunds

```php
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$refund = Payrex::refunds()->create(
    $order->payment_id, // the payment's ID (pay_…), kept from $paymentIntent->latestPaymentId
    5000,
    RefundReason::RequestedByCustomer,
    remarks: 'Changed their mind.',
);
```

The refund's final status arrives with `RefundUpdated`. QR Ph payments cannot be refunded. A refund is never retried and PayRex has no idempotency keys, so claim the order first (`Order::query()->whereKey($order->id)->where('status', 'paid')->update(['status' => 'refunding'])` returns `1` for only one request), and set it back with the same kind of query when PayRex refuses with a `PayrexApiException` (the model in memory still says `paid`, so `$order->update()` would send nothing).

## Hold Then Capture (Cards)

```php
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntents()->create(
    50000,
    paymentMethods: ['card'],
    paymentMethodOptions: ['card' => ['capture_type' => CaptureType::Manual]],
);

// After PaymentIntentAmountCapturable: capture all or part, or cancel to release the hold
Payrex::paymentIntents()->capture($paymentIntent->id, 42000);
Payrex::paymentIntents()->cancel($paymentIntent->id);
```

## Errors

```php
use Illuminate\Validation\ValidationException;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Facades\Payrex;

try {
    $paymentIntent = Payrex::paymentIntents()->create($amount);
} catch (InvalidRequestException $exception) {
    throw ValidationException::withMessages($exception->errorsByParameter() ?: ['payment' => $exception->getMessage()]);
} catch (ApiConnectionException) {
    return back()->with('error', 'Payments are unavailable right now. Please try again.');
}
```

- `PayrexException` is the parent of every failure of a call: `PayrexApiException` (with `AuthenticationException`, `InvalidRequestException`, `ResourceNotFoundException`, `RateLimitException`), `ApiConnectionException` and `UnexpectedResponseException`.
- `errorsByParameter()` is empty for an error about no field, such as `action_not_allowed` when PayRex refuses the request, so fall back to the message: a `ValidationException` without messages shows nothing on the form.
- `$exception->firstError()?->code` is an `ErrorCode`, or null for a code this package does not know; `$exception->hasErrorCode(ErrorCode::ParameterBelowMinimum)` checks for one. `$exception->requestId` identifies the request for PayRex support.
- `MissingSecretKeyException` is not a `PayrexException`: an unset `PAYREX_SECRET_KEY` is a configuration error to fix, not a payment failure to catch.

## Lists

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$page = Payrex::customers()->list(limit: 20);            // PayrexCollection: one page, $page->hasMore
$paginator = Payrex::customers()->paginate(perPage: 20); // Laravel CursorPaginator, for a page with links

foreach (Payrex::customers()->lazy() as $customer) {
    // Every customer; the next page of 100 is requested when the loop reaches it
}
```

Customers, checkout sessions, billing statements and webhook endpoints have `list()`, `paginate()` and `lazy()`. Payout transactions take the payout ID first: `Payrex::payoutTransactions()->paginate($payoutId)`.

## A PayRex Account per Tenant

```php
$payrex = Payrex::withSecretKey($tenant->payrex_secret_key);

$paymentIntent = $payrex->paymentIntents()->create(10000);
```

- On a model, override `payrexClient()` to return the tenant's client.
- For webhooks, give each tenant a route and pick the secret per request with `VerifyWebhookSignature::resolveSecretUsing(fn (Request $request): ?string => …)`. Returning `null` refuses the request with a 403.

## Testing

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;

it('refunds an order', function () {
    Payrex::fake([
        'POST refunds' => ['status' => 'pending'],
        'GET payment_intents/*' => PayrexFake::sequence(['status' => 'processing'], ['status' => 'succeeded']),
        'POST payment_intents' => PayrexFake::error(400, 'parameter_below_minimum', 'Amount is too low.', 'amount'),
    ]);

    // ... call your code ...

    Payrex::assertSent('POST refunds', ['amount' => 5000, 'metadata.order_id' => '1042']);
    Payrex::assertNotSent('DELETE customers/*');
});
```

- `Payrex::fake()` answers every endpoint with realistic sample data, copies the parameters you sent into the fields the sample has (a sent `customer_id` also becomes the `customer` relation's ID) and records each request. Without it, tests send real requests.
- Keys are `'METHOD path'` with `*` wildcards; a value is an array merged over the sample, an exception to throw, a closure that receives the `RecordedRequest`, or `PayrexFake::sequence(...)`. For a list, an array of arrays gives the items, and `'has_more' => true` beside them marks more pages for `paginate()`. `lazy()` asks for each next page, so answer it with `PayrexFake::sequence()`, one page per response and the last without `has_more`.
- `assertSent()` compares values as the text PayRex receives, so `1042` and `'1042'` match; dot paths reach into nested parameters. Also `assertSentExactly()`, `assertNotSent()`, `assertSentCount()` and `assertNothingSent()`.
- `Payrex::shouldReceive()` throws: the client is final. Use the fake.
- Add `InteractsWithPayrex` to the base test case, then `$this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded, ['amount_received' => 99900, 'metadata' => ['order_id' => (string) $order->id]])` sends a signed delivery through the route and your listeners. The route is registered at boot, so the test environment needs `PAYREX_WEBHOOK_SECRET` or `PAYREX_WEBHOOK_ENABLED=true` (in `phpunit.xml`).
- `WebhookPayload::event(PaymentIntentSucceeded::class, [...])` builds a typed event to hand to one listener.
