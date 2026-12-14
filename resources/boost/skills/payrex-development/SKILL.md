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

`redirect()` sends the customer to PayRex's checkout page: a 303 redirect, or a 409 with `X-Inertia-Location` for an Inertia visit. Use the fluent `Payrex::checkout()` builder (or `Payrex::checkoutSessions()->create()`):

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$session = Payrex::checkout()
    ->item('Pro Plan', 99900)
    ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash, PaymentMethodType::Maya])
    ->successUrl(route('checkout.success'))
    ->cancelUrl(route('checkout.cancel'))
    ->withMetadata('order_id', (string) $order->id)
    ->create();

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

- The route `payrex.webhook` (path `payrex/webhook`) is auto-enabled once any webhook secret is configured (string or array). It is outside the `web` group, so CSRF does not apply. It checks the signature (supporting comma-separated or array secrets for zero-downtime rotation) and runs each event ID once (configure `PAYREX_WEBHOOK_CACHE_STORE` for a dedicated non-evicting store, and `PAYREX_WEBHOOK_QUEUE` to dispatch via `ProcessWebhook` asynchronously with atomic execution locks and `[10, 60]` retry backoff). A route of your own in `routes/web.php` needs `withoutMiddleware(PreventRequestForgery::class)` on Laravel 13 (`ValidateCsrfToken::class` on Laravel 12), or `preventRequestForgery(except: ['payrex/webhook'])` in `bootstrap/app.php`.
- A queued retry or a resend from the dashboard can run a listener twice, even at the same moment. Change the order in one conditional query, as above, or read it with `lockForUpdate()` inside `DB::transaction()` and send mail only after the transaction. Never check the status and then update in two steps.
- `$event->id()`, `$event->eventType()`, `$event->isLiveMode()`, `$event->isTestMode()`, `$event->createdAt()` and `$event->previousAttributes()` read the envelope. `WebhookFailed` fires on synchronous webhook failures or terminal queue failure via `ProcessWebhook::failed()`, carrying `$payload`, `$exception`, and `$attempt`.
- A listener that throws makes PayRex send the webhook again, for up to 3 days. For async processing, enable built-in `PAYREX_WEBHOOK_QUEUE=webhooks` (which runs `ProcessWebhook` and keeps your listeners synchronous) rather than putting `ShouldQueue` directly on listeners in sync webhook mode—otherwise `WebhookController` marks the event `handled` for 4 days immediately on dispatch, and PayRex Dashboard resends will silently return `200 OK` if the queued listener permanently fails. `ProcessWebhook::failed()` releases the deduplication lock automatically.
- `php artisan payrex:webhook-create` registers the endpoint with PayRex and prints the `PAYREX_WEBHOOK_SECRET=` line. `php artisan payrex:webhook-test payment_intent.succeeded --data=metadata.order_id=1042 --data=amount=99900` dispatches a sample event to the listeners, with the fields they read set to a real order's (`--data` once per field; dot paths for nested fields).
- In your own controller, `Payrex::constructEvent($request->getContent(), (string) $request->header('Payrex-Signature'))` verifies a payload and returns the typed event, and `Payrex::dispatchWebhook($event)` (or `PayrexEvent::dispatchWebhook($event->payload)`) runs `WebhookReceived` and the matching typed event. It throws `WebhookVerificationException` for a bad signature (answer with 403) and `MissingWebhookSecretException` (a `RuntimeException`, not a `PayrexException`) when `PAYREX_WEBHOOK_SECRET` is empty so misconfiguration surfaces as a reported 500 rather than a 403. Unlike the built-in route, it does not deduplicate deliveries or emit `WebhookProcessed` / `WebhookFailed`.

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

// Charge it later without the customer present (pass a PaymentMethod DTO or pass paymentMethods: with an ID)
$paymentIntent = $user->chargeWithPayrex(
    99900,
    $user->payment_method_id,
    paymentMethods: ['gcash'],
    description: 'Pro Plan, December',
);
```

- Keep the saved method from `SetupIntentSucceeded`: `User::findByPayrexCustomerId($event->data()->customerId)?->update(['payment_method_id' => $event->data()->paymentMethodId])`.
- `chargeWithPayrex()` cancels the intent it created when PayRex definitively refuses the method with a 4xx error, then throws (leaving the intent untouched on connection timeouts or 5xx errors). The charge is confirmed by `PaymentIntentSucceeded`.
- `$user->ensurePayrexCustomerId()` returns the customer ID and creates the customer only when the model has none. `$user->payrexPaymentMethods()` lists saved methods; `$user->deletePayrexPaymentMethod($id)` removes one.

## Refunds

```php
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Facades\Payrex;

// Partial or explicit refund (accepts Payment DTO or pay_… ID)
$refund = Payrex::refunds()->create(
    $order->payment_id, // the payment's ID (pay_…), kept from $paymentIntent->latestPaymentId
    5000,
    RefundReason::RequestedByCustomer,
    remarks: 'Changed their mind.',
);

// Or refund the entire remaining refundable balance in one call
$refund = Payrex::refunds()->full($order->payment_id, RefundReason::RequestedByCustomer);
```

Check `$payment->isRefundable()` before showing a refund button (it checks `refundableAmount() > 0`, matching `Payrex::refunds()->full()`). PayRex sets `refunded` to `true` for both partial and full refunds, so use `$payment->isFullyRefunded()`, `$payment->isPartiallyRefunded()`, and `$payment->refundableAmount()` to distinguish them. `Payrex::refunds()->full()` throws `InvalidStateException` when no refundable balance remains. The refund's final status arrives with `RefundUpdated`. A refund is never retried and PayRex has no idempotency keys, so claim the order first (`Order::query()->whereKey($order->id)->where('status', 'paid')->update(['status' => 'refunding'])` returns `1` for only one request), and set it back with the same kind of query only when PayRex definitively refuses with a non-retryable 4xx (`$exception->isClientError() && ! $exception->isRetryable()`).

## Billing Statements

Create a draft statement, attach line items, finalize it, and email it (or redirect the customer to its hosted URL via `$billingStatement->redirect()`). Individual line items can also be fetched with `Payrex::billingStatementLineItems()->retrieve($id)`:

```php
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$billingStatement = Payrex::billingStatements()->create(
    customerId: $user->ensurePayrexCustomerId(),
    description: 'February Retainer',
    paymentSettings: PaymentSettings::make(paymentMethods: [PaymentMethodType::Card, PaymentMethodType::GCash]),
    metadata: ['invoice_id' => (string) $invoice->id],
);

Payrex::billingStatementLineItems()->create($billingStatement, 'Engineering', unitPrice: 500000, quantity: 2);
Payrex::billingStatements()->update($billingStatement, dueAt: now()->addDays(30));

$billingStatement = Payrex::billingStatements()->finalize($billingStatement);
Payrex::billingStatements()->send($billingStatement);
```

## Hold Then Capture (Cards)

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntent(50000)
    ->paymentMethods(['card'])
    ->manualCapture()
    ->create();

// After PaymentIntentAmountCapturable: omit amount to capture full amountCapturable, pass a partial amount, or cancel
Payrex::paymentIntents()->capture($paymentIntent->id);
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

- `PayrexException` is the parent of every failure of a call: `PayrexApiException` (with `AuthenticationException`, `InvalidRequestException` for 400/422, `ResourceNotFoundException`, `RateLimitException`), `ApiConnectionException`, `InvalidStateException`, `InvalidClientSecretException`, `WebhookVerificationException`, and `UnexpectedResponseException`.
- `errorsByParameter()` is empty for an error about no field, such as `action_not_allowed` when PayRex refuses the request, so fall back to the message: a `ValidationException` without messages shows nothing on the form.
- `$exception->firstError()?->code` is an `ErrorCode` (or null for unknown codes) and `$exception->firstError()?->rawCode()` always returns the raw string code; `$exception->hasErrorCode(ErrorCode::ParameterBelowMinimum)` accepts an `ErrorCode` or raw string. Use `$exception->isClientError()`, `$exception->isServerError()`, and `$exception->isRetryable()` (`408`/`429`/`5xx`). `$exception->requestId` identifies the request for PayRex support.
- `MissingSecretKeyException` and `MissingWebhookSecretException` are not `PayrexException`s: an unset `PAYREX_SECRET_KEY` or `PAYREX_WEBHOOK_SECRET` is a configuration error to fix, not a payment or signature failure to catch.

## Lists

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$page = Payrex::customers()->list(limit: 20);            // PayrexCollection: one page, $page->hasMore
$paginator = Payrex::customers()->paginate(perPage: 20); // Laravel CursorPaginator, for a page with links

foreach (Payrex::customers()->lazy() as $customer) {
    // Every customer; the next page of 100 is requested when the loop reaches it
}
```

Customers, checkout sessions, billing statements and webhook endpoints have `list()`, `paginate()` and `lazy()`. Payout transactions take the payout ID first (`Payrex::payoutTransactions()->paginate($payoutId)`), and a customer's saved payment methods also support `Payrex::customers()->paginatePaymentMethods($customerId)` and `Payrex::customers()->lazyPaymentMethods($customerId)`.

## A PayRex Account per Tenant

```php
$payrex = Payrex::withSecretKey($tenant->payrex_secret_key);

$paymentIntent = $payrex->paymentIntents()->create(10000);
```

- On a model, override `payrexClient()` to return the tenant's client, or run a scoped operation with `$user->withPayrexClient($payrex, fn ($billable) => …)`.
- For webhooks, give each tenant a route and pick the secret(s) per request with `VerifyWebhookSignature::resolveSecretUsing(fn (Request $request): string|array|null => …)` (supports secret rotation; call `VerifyWebhookSignature::clearSecretResolver()` to reset). Returning `null` refuses the request with a 403.
- Tenant-scoped fluent builders (`$payrex->checkout()->forCustomer($user)` and `$payrex->paymentIntent(10000)->forCustomer($user)`) defer customer creation until creation runs, honor custom `createAsPayrexCustomer()` overrides, and automatically use that tenant's secret key.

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
- `assertSent()` compares values as the text PayRex receives, so `1042` and `'1042'` match; dot paths reach into nested parameters. Also `assertSentExactly()`, `assertSentTimes()`, `assertSentWithSecretKey()`, `assertNotSent()`, `assertSentCount()` and `assertNothingSent()`.
- `Payrex::shouldReceive()` throws: the client is final. Use the fake.
- Add `InteractsWithPayrex` to the base test case, then `$this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded, ['amount_received' => 99900, 'metadata' => ['order_id' => (string) $order->id]])` sends a signed delivery through the route and your listeners, automatically registering `payrex.webhook` on the fly when no webhook secret was set at boot.
- `WebhookPayload::event(PaymentIntentSucceeded::class, [...])` builds a typed event to hand to one listener.
