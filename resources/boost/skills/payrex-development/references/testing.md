# Testing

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

## The Fake

- `Payrex::fake()` answers every endpoint with realistic sample data, copies the parameters you sent into the fields the sample has and records each request. Without it, tests send real requests.
- Keys are `'METHOD path'` with `*` wildcards. A value is an array merged over the sample, an exception to throw, a closure that receives the `RecordedRequest`, or `PayrexFake::sequence(...)`.
- For a list, an array of arrays gives the items, and `'has_more' => true` beside them marks more pages for `paginate()`. `lazy()` asks for each next page, so answer it with `PayrexFake::sequence()`, one page per response and the last without `has_more`.
- A captured payment intent, or one an override sets to `'status' => 'succeeded'`, has a payment (`latestPaymentId`). `capture()` without an amount reads the intent first, so set `'GET payment_intents/*' => ['status' => 'awaiting_capture']` for it.
- The fake does not apply PayRex's own rules: it accepts an amount below the minimum, or a refund larger than the payment. Test a refusal with `PayrexFake::error()`.
- A client built with `PayrexClient::make()` is not faked and sends real requests.
- `Payrex::shouldReceive()` throws: the client is final. Use the fake.

## Assertions

- `assertSent()` compares values as the text PayRex receives, so `1042` and `'1042'` match. Dot paths reach into nested parameters. Parameters you do not list are ignored.
- `assertSentExactly()` also fails when any other parameter was sent.
- Also `assertSentTimes()`, `assertSentWithSecretKey()`, `assertNotSent()`, `assertSentCount()` and `assertNothingSent()`.

## Webhooks

- Add `InteractsWithPayrex` to the base test case. `$this->postPayrexWebhook(WebhookEventType::PaymentIntentSucceeded, ['amount_received' => 99900, 'metadata' => ['order_id' => (string) $order->id]])` then sends a signed delivery through the route and your listeners, also when no webhook secret is configured.
- `WebhookPayload::event(PaymentIntentSucceeded::class, [...])` builds a typed event to hand to one listener.
