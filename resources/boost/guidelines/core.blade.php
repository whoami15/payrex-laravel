## PayRex (legionhq/laravel-payrex)

This application takes payments with PayRex, a Philippine payment platform, through `legionhq/laravel-payrex`. Activate the `payrex-development` skill before you write or change payment code or its tests.

- Go through the `Payrex` facade and its typed objects. Never call the PayRex API with `Http`.
- Amounts are integers in centavos: ₱999.00 is `99900`. An amount with a decimal point throws, but a plain `3000` is charged as ₱30.00.
- Mark an order as paid in a listener for `PaymentIntentSucceeded`, never on the success page. A listener can run twice, so change the order in one conditional query.
- Keep one open checkout session or payment intent per order. Otherwise a customer can pay the same order twice.
- PayRex has no idempotency keys. After an `ApiConnectionException` or a `ChargeUnconfirmedException` the payment may have gone through, so check before you send it again.
- In tests, call `Payrex::fake()` and check what was sent with `Payrex::assertSent()`. The facade cannot be mocked.
