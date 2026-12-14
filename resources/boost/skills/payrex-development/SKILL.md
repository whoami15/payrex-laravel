---
name: payrex-development
description: Build payments with PayRex through legionhq/laravel-payrex. Use when adding or changing checkout sessions, payment intents for PayRex Elements, saved card, GCash or Maya payment methods, refunds, hold-then-capture, billing statements, PayRex webhook listeners, a PayRex account per tenant, PayRex error handling, or tests that use Payrex::fake().
---

# PayRex Development

`legionhq/laravel-payrex` wraps the PayRex API (a Philippine payment platform) in a facade, typed data objects, Laravel events for webhooks and a fake for tests. Full documentation: https://payrexlaravel.com

Read the reference file of a topic before you write code for it:

- `references/checkout.md`: PayRex's hosted payment page, with one open session per order
- `references/elements.md`: a payment form on your own page with PayRex.js, and holding a card payment to capture it later
- `references/webhooks.md`: event listeners, repeated deliveries, the webhook route and its Artisan commands
- `references/saved-payment-methods.md`: the `HasPayrexCustomer` trait, saving a payment method and charging it later
- `references/refunds.md`: full and partial refunds
- `references/billing-statements.md`: statements that PayRex emails to a customer
- `references/multi-tenancy.md`: a PayRex account per tenant
- `references/testing.md`: `Payrex::fake()`, its overrides and assertions, and signed webhooks in tests

## Requests

```php
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntents()->create(
    $order->total,
    paymentMethods: [PaymentMethodType::Card, PaymentMethodType::GCash],
    metadata: ['order_id' => (string) $order->id],
);

// The same with the fluent builder
$paymentIntent = Payrex::paymentIntent($order->total)
    ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash])
    ->withMetadata('order_id', (string) $order->id)
    ->create();
```

- Call `Payrex::<resource>()-><method>()`, the builders `Payrex::checkout()` and `Payrex::paymentIntent($amount)`, or the methods of the `HasPayrexCustomer` trait. Never call `api.payrexhq.com` with `Http`. `Payrex::request()` is only for an endpoint the package has no method for.
- Arguments PayRex requires come first and can be passed by position. Pass everything else by name. `params:` is always last and only carries parameters that have no named argument.
- An argument for an ID also takes the data object: `Payrex::paymentIntents()->cancel($paymentIntent)`.
- An enum argument takes the case or its value: `RefundReason::RequestedByCustomer` or `'requested_by_customer'`.
- A Laravel collection or an Eloquent model inside the parameters is refused: pass `->all()` or the attribute you mean. An empty list, such as `paymentMethods: []`, is refused too: leave the argument out. An empty `metadata` array is not sent, so it clears nothing.
- Leave `currency` out. PayRex supports only PHP, and the package sends it.
- Keep the secret key in `PAYREX_SECRET_KEY` and the webhook secret (`whsk_…`) in `PAYREX_WEBHOOK_SECRET`. The browser may only see the public key, `Payrex::publicKey()`.

## Amounts

- Amounts are integers in centavos: ₱999.00 is `99900`. An amount with a decimal point throws, but a plain `3000` is charged as ₱30.00.
- Store totals in centavos, in an integer column, as the examples here do.
- When the app stores pesos, send `(int) round($order->total * 100)` and compare with `$paymentIntent->amountReceived / 100`. Cast the column (`'total' => 'decimal:2'`), even an integer column: a conversion you forget then throws.
- To show an amount, use Laravel's `Number::currency($payment->amount / 100, 'PHP')`.
- A `quantity` with a fraction throws too: for 2.5 kg, send one item with its total amount.

## Results

- Data objects are readonly, with camelCase properties: `$paymentIntent->amountReceived`. Array access gives the raw field: `$paymentIntent['amount_received']`.
- A related resource has an object property and an ID property: `customer` and `customerId`.
- Ask the object instead of comparing statuses: `$paymentIntent->isSucceeded()`, `$paymentIntent->canBeCaptured()`, `$payment->isFullyRefunded()`, `$billingStatement->canBeVoided()`.
- A status or type the package does not know is `null`. The raw field still has its text.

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

- `PayrexException` is the parent of every failure of a call: `PayrexApiException` (with `InvalidRequestException` for 400 and 422, `AuthenticationException`, `ResourceNotFoundException` and `RateLimitException`), `ApiConnectionException`, `ChargeUnconfirmedException`, `InvalidStateException`, `InvalidClientSecretException`, `WebhookVerificationException` and `UnexpectedResponseException`.
- A request that creates or changes something is never retried, because PayRex has no idempotency keys. After an `ApiConnectionException` on such a request, PayRex may still have processed it, so check before you send it again.
- `errorsByParameter()` is empty for an error about no field, such as `action_not_allowed`. Fall back to the message, as above: a `ValidationException` without messages shows nothing on the form.
- `$exception->hasErrorCode(ErrorCode::ParameterBelowMinimum)` checks for a code, `$exception->isRetryable()` is true for `408`, `429` and `5xx`, and `$exception->requestId` identifies the request for PayRex support.
- `MissingSecretKeyException` and `MissingWebhookSecretException` are not `PayrexException`s: an unset key is a configuration error to fix, not a failed payment to catch.

## Lists

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$page = Payrex::customers()->list(limit: 20);            // PayrexCollection: one page, $page->hasMore
$paginator = Payrex::customers()->paginate(perPage: 20); // Laravel CursorPaginator, for a page with links

foreach (Payrex::customers()->lazy() as $customer) {
    // Every customer; the next page of 100 is requested when the loop reaches it
}
```

Customers, checkout sessions, billing statements and webhook endpoints have all three. Payout transactions take the payout ID first: `Payrex::payoutTransactions()->paginate($payoutId)`. A customer's saved payment methods come from `Payrex::customers()->paymentMethods($customerId)`, one page that takes `limit`, `before` and `after`.
