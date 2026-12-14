# Design

The reason for every design decision and what it costs, and what PayRex's API did in live tests. The code, the tests and the other documents refer to a decision by its number (D22, D30, …). A later decision wins over an earlier one and says so (D22 supersedes D1's array-first rule and D17).

The package was rewritten in November 2026, and the rewrite is released as 1.0. In this document, **v1** is the code before the rewrite and **v2** is the rewrite.

## 1. Intent

v1 wraps the PayRex API as it existed in March 2026. Since then PayRex shipped saved payment methods (setup intents, payment methods, customer sessions), payment intent update/attach, and new webhook events. v1 also promises things PayRex does not do (idempotency keys), mangles some request bodies, and returns loosely typed data.

v2 is a breaking major release that:

1. Covers the PayRex API as it behaves **today** (verified against the live test API on 2026-11-13, not just the docs).
2. Makes the package's promises true: nothing in the public API pretends to do something PayRex ignores.
3. Returns data consumers can rely on without `instanceof` checks and array digging.
4. Ships a first-class test fake so consumers stop hand-writing `Http::fake()` payloads.
5. Keeps the call style (`Payrex::paymentIntents()->create([...])`) so upgrading is mostly mechanical.

The docs site and the demo app are separate projects.

## 2. Goals, non-goals, anti-goals

**Goals**

- Every endpoint in section 4 is callable through a typed resource method.
- Every webhook event type the API accepts (section 5) has an event class.
- `composer analyse && composer test && composer format` is clean at the end of every task.

**Non-goals**

- Typed request builder classes for every request. Only checkout sessions and payment intents have a fluent builder (D26). Named arguments on the resource methods give the same discoverability with far less surface (D22), and `$params` stays the pass-through for anything PayRex adds before the package does.
- Multi-account configuration (several named accounts in the config file). `Payrex::withSecretKey()` (D22) covers the per-tenant case; `PayrexClient::make()` covers the rest.
- Money value objects. Amounts stay `int` centavos.
- Auto-pagination inside a collection (v1's `autoPaginate()`). Lazy iteration through a resource method is in scope since D23.
- Renaming the Composer package, the namespace, or `payoutTransactions()`.
- Switching request bodies to JSON (see decision D3).

**Anti-goals** (v2 fails if any of these happen)

- A retried request can create a second payment, refund, or other resource.
- Hydrating a successful API response throws because a field has an unexpected type or is missing.
- A consumer's webhook listener runs twice for one PayRex event when the first run succeeded.
- A new dependency is added to `composer.json` `require`.

## 3. Platform

| Item | v1 | v2 |
|---|---|---|
| PHP | `^8.2` | `^8.3` |
| Laravel | `illuminate/*` `^11.0\|^12.0\|^13.0` | `laravel/framework` `^12.25\|^13.0` |
| `orchestra/testbench` | `^9.0\|^10.0\|^11.0` | `^10.5\|^11.0` |
| CI PHP matrix | 8.3, 8.4 | 8.3, 8.4, 8.5, and 8.6 with Laravel 13 |
| CI Laravel matrix | 11, 12, 13 | 12, 13 |

`laravel/prompts` is required directly, for the commands. `guzzlehttp/psr7` and `psr/http-message` are gone, because request bodies use Laravel's `withBody()` (D26).

## 4. API surface (verified live, 2026-11-13)

Base URL `https://api.payrexhq.com`. Auth: HTTP basic, secret key as username, empty password. Bodies: `application/x-www-form-urlencoded`. Every response carries an `X-Request-Id` header. No rate-limit headers are sent.

Legend: **v1** = already in the package. **new** = added in v2. **undoc** = works but is absent from PayRex's API reference.

| Method | Path | Returns | Status |
|---|---|---|---|
| POST | `/payment_intents` | PaymentIntent | v1 |
| GET | `/payment_intents/:id` | PaymentIntent | v1 |
| PUT | `/payment_intents/:id` | PaymentIntent | **new** |
| POST | `/payment_intents/:id/cancel` | PaymentIntent | v1 |
| POST | `/payment_intents/:id/capture` | PaymentIntent | v1 |
| POST | `/payment_intents/:id/attach` | PaymentIntent | **new** |
| GET | `/payments/:id` | Payment | v1 |
| PUT | `/payments/:id` | Payment | v1 |
| POST | `/refunds` | Refund | v1 |
| PUT | `/refunds/:id` | Refund | v1 |
| POST | `/customers` | Customer | v1 |
| GET | `/customers` | list of Customer | v1 |
| GET | `/customers/:id` | Customer | v1 |
| PUT | `/customers/:id` | Customer | v1 |
| DELETE | `/customers/:id` | Deleted | v1 |
| GET | `/customers/:id/payment_methods` | list of PaymentMethod | **new** |
| DELETE | `/customers/:id/payment_methods/:payment_method_id` | Deleted | **new** |
| POST | `/customer_sessions` | CustomerSession | **new** |
| GET | `/customer_sessions/:id` | CustomerSession | **new**, undoc |
| POST | `/setup_intents` | SetupIntent | **new** |
| GET | `/setup_intents/:id` | SetupIntent | **new** |
| POST | `/setup_intents/:id/cancel` | SetupIntent | **new** |
| POST | `/checkout_sessions` | CheckoutSession | v1 |
| GET | `/checkout_sessions` | list of CheckoutSession | **new**, undoc |
| GET | `/checkout_sessions/:id` | CheckoutSession | v1 |
| POST | `/checkout_sessions/:id/expire` | CheckoutSession | v1 |
| POST | `/billing_statements` | BillingStatement | v1 |
| GET | `/billing_statements` | list of BillingStatement | v1 |
| GET | `/billing_statements/:id` | BillingStatement | v1 |
| PUT | `/billing_statements/:id` | BillingStatement | v1 |
| DELETE | `/billing_statements/:id` | Deleted | v1 |
| POST | `/billing_statements/:id/finalize` `/void` `/mark_uncollectible` `/send` | BillingStatement | v1 |
| POST | `/billing_statement_line_items` | BillingStatementLineItem | v1 |
| PUT | `/billing_statement_line_items/:id` | BillingStatementLineItem | v1 |
| DELETE | `/billing_statement_line_items/:id` | Deleted | v1 |
| GET | `/payouts/:id/transactions` | list of PayoutTransaction | v1 |
| POST | `/webhooks` | WebhookEndpoint | v1 |
| GET | `/webhooks` | list of WebhookEndpoint | v1 |
| GET | `/webhooks/:id` | WebhookEndpoint | v1 |
| PUT | `/webhooks/:id` | WebhookEndpoint | v1 |
| DELETE | `/webhooks/:id` | Deleted | v1 |
| POST | `/webhooks/:id/enable` `/disable` | WebhookEndpoint | v1 |

Confirmed **not** to exist (404 `route_not_found`): `GET /payouts`, `GET /payouts/:id`, `GET /payments`, `GET /refunds`, `GET /refunds/:id`, `GET /events`, `GET /payment_intents`, `GET /setup_intents`, `GET /payment_methods`, `GET /payment_methods/:id`, `GET /customer_sessions`.

### New request parameters

| Endpoint | Parameters |
|---|---|
| `POST /setup_intents` | `customer_id` (required), `payment_methods` (list: `card`, `gcash`, `maya`), `usage` (`on_session` default, or `off_session`), `description`, `metadata` |
| `POST /customer_sessions` | `customer_id` (required), `payment_intent_id`, `components[payment_element][payment_method_save\|payment_method_remove\|payment_method_redisplay]` = `enabled`\|`disabled` (all default `disabled`) |
| `PUT /payment_intents/:id` | `amount`, `description`, `customer_id` |
| `POST /payment_intents/:id/attach` | `payment_method_id` (required) |
| `GET /customers/:id/payment_methods` | `limit`, `before`, `after` |
| `GET /checkout_sessions` | `limit`, `before`, `after` |

### Response shapes

Real, sanitized responses are in `tests/fixtures/`, `stubs/` and `contributing/api-samples/`, which has the ones no test needs. Some fixtures are samples from PayRex's documentation instead. Three of those could not be captured, so treat their fields as less certain: `stubs/payout.json`, and `payment.refunded.json` and `payout.created.json` in `tests/fixtures/webhooks/`.

### Observed behaviors the code must handle

| # | Behavior | Evidence |
|---|---|---|
| Q1 | `Idempotency-Key` is ignored: the same key sent twice created two payment intents. | live test |
| Q2 | A list of objects is encoded as `key[][field]=…`. The server starts a new list element when it sees a field name the current element already has. If an element's first field is one the previous element lacks, that field is attached to the **previous** element. | live test: a `description` meant for item 2 landed on item 1 |
| Q3 | `metadata[]=value` (what v1's regex produces from `metadata[123]`) is silently dropped; `metadata[123]=value` is stored. | live test |
| Q4 | Nested related objects are sometimes partial: `checkout_session.customer` has data but no `id` (the ID is in the sibling `customer_id`); `billing_statement.customer` has only `id`, `name`, `email`; `billing_statement.payment_intent` has a subset of fields. | `stubs/checkout_session.json`, `stubs/billing_statement.json` |
| Q5 | A related object can arrive as a bare ID string: `billing_statement.payment_intent.latest_payment` is `"pay_…"` in the `billing_statement.paid` webhook. | `tests/fixtures/webhooks/billing_statement.paid.json` |
| Q6 | Unset timestamps are `0`, not `null` (`created_at: 0` on a deleted customer nested in a payment; `due_at: 0` on drafts). | `stubs/payment.json` |
| Q7 | `POST /billing_statements/:id/send` returns an empty body. v1 already falls back to a retrieve; keep that. | v1 source |
| Q8 | Errors are `{"errors":[{"code","detail","parameter"?}]}`. `parameter` is present for validation errors and some 404s. A wrong path returns 404 with code `route_not_found`; a missing resource returns 404 with `resource_not_found`. | `tests/fixtures/errors/` |
| Q9 | Webhook payloads put the resource directly under `data` and `previous_attributes` at the top level. PayRex's docs show `data.resource` and `data.previous_attributes`; the docs are wrong. | `tests/fixtures/webhooks/*.json`, official PHP SDK |
| Q10 | Setup intents are labelled "closed beta" in the docs but work in test mode. Live mode may need PayRex to enable them. | live test |
| Q11 | JSON request bodies are accepted on POST and PUT. Undocumented; both official SDKs send form-encoded. | live test |
| Q12 | `POST /billing_statements` validates `setup_future_usage` (absent from the API reference): only `on_session` is accepted and stored; `off_session`, `none` and other values return `parameter_invalid`. `PUT /billing_statements/:id` silently ignores it, even invalid values. The official PHP SDK only exposes it as a response field. Reachable only through `$params` on `create()` (D20 removed the named argument). | live test, 2026-11-14 |
| Q13 | Verified end to end through the demo app (2026-11-14, test mode): a GCash method saved with a setup intent and PayRex.js `attachPaymentMethod()`; `POST /payment_intents/:id/attach` returns the intent in `processing`, then `payment_intent.succeeded` arrives; `setup_intent.succeeded` carries `previous_attributes.status = awaiting_action` (a status the docs do not list); `payment_methods` is optional on payment intent create and defaults to every enabled method, including `shopeepay`; a full refund sent `refund.created` but no `payment.refunded` within five minutes; PayRex's test authorization host (`sources.payrexhq.com`) answers 403 to headless Chrome's user agent. | live test, 2026-11-14 |
| Q14 | `POST /checkout_sessions` accepts and stores `statement_descriptor` and rejects a long value with `parameter_above_maximum`, although the API reference does not list it. Exposed as the `statementDescriptor` named argument. | live test, 2026-11-15 |
| Q15 | Billing statement transitions (test mode): `open → void → uncollectible` and `open → uncollectible → void` both succeed. From `draft`, void and mark uncollectible fail with 400 `resource_invalid_state` ("Only billing statements with 'open' or 'uncollectible' status can be voided"; "… 'open' or 'void' status can be marked as uncollectible"). `resource_invalid_state` was missing from `ErrorCode`; added. A ShopeePay attach through PayRex.js in headless Chrome failed with `parameter_required` for `device_guid`, `device_session_guid` and `application_device_guid` (GCash needed none), so ShopeePay refund support stays unverified. | live test, 2026-11-15 |
| Q17 | A request PayRex refuses gets HTTP 400 `{"errors":[{"code":"action_not_allowed","detail":"Action not allowed"}]}`, whether the key is valid, invalid or missing. An unknown route still answers `404 route_not_found`. The code is undocumented: PayRex's Error Codes page lists `auth_invalid` for a bad key. Such a refusal is therefore an `InvalidRequestException` with `ErrorCode::ActionNotAllowed`, not an `AuthenticationException`. Live test calls last worked on 2026-11-16 (Q16), so the required parameters for D22 were read from PayRex's API reference and not probed live. | live test, 2026-12-14 |
| Q16 | A `before` page is returned in display order (newest first), the same as an `after` page: with six customers at positions 0–5, `GET /customers?limit=2&before=<pos 3>` returns positions `[1,2]`, not `[2,1]`. `has_more` on a `before` page says whether earlier items exist. A paginator must not reverse it. | live test through `paginate()`, 2026-11-16 |

## 5. Webhook events

The API validates event names when a webhook is created, which gave an authoritative list.

| Event type | v1 | v2 class | `data()` type |
|---|---|---|---|
| `payment_intent.succeeded` | yes | `PaymentIntentSucceeded` | `PaymentIntent` |
| `payment_intent.amount_capturable` | yes | `PaymentIntentAmountCapturable` | `PaymentIntent` |
| `payment.refunded` | **no** | `PaymentRefunded` | `Payment` |
| `setup_intent.succeeded` | **no** | `SetupIntentSucceeded` | `SetupIntent` |
| `cash_balance.funds_available` | yes | `CashBalanceFundsAvailable` | `PayrexObject` |
| `checkout_session.expired` | yes | `CheckoutSessionExpired` | `CheckoutSession` |
| `payout.created` | **no** | `PayoutCreated` | `Payout` |
| `payout.deposited` | yes | `PayoutDeposited` | `Payout` |
| `refund.created`, `refund.updated` | yes | `RefundCreated`, `RefundUpdated` | `Refund` |
| `billing_statement.*` (10 types) | yes | unchanged | `BillingStatement` |
| `billing_statement_line_item.*` (3 types) | yes | unchanged | `BillingStatementLineItem` |
| any other type | n/a | `WebhookReceived` only | `PayrexObject` |

Rejected by the API, so **not** added: `payment_intent.awaiting_capture` (PayRex's docs list it; the real name is `amount_capturable`), `payment.paid`, `payment.failed`, `payment_method.attached`, `payout.failed`, `checkout_session.completed`, `customer.created`.

## 6. Decisions

Each decision is final. The reason is recorded so an implementer can judge edge cases the plan does not mention.

**D1. Keep the resource call style.** *Superseded in part by D22: a v1 array call no longer works.* The original rule was that every v1 call such as `Payrex::paymentIntents()->create([...])` keeps working unchanged. Parameters may contain `BackedEnum` instances (sent as their value) and `DateTimeInterface` instances (sent as a Unix timestamp); `null` values are omitted. Named arguments are added on top and are the recommended style (D17).

**D2. Remove idempotency keys.** The `?string $idempotencyKey` parameter is removed from every method and `ApiResource::idempotencyHeader()` is deleted. Reason: Q1. Keeping it tells consumers a retry is safe when it is not.

**D3. Stay form-encoded, with a purpose-built encoder.** `FormEncoder` replaces v1's regex over the encoded body. It fixes Q2 (reorders each list element so its first field is one the previous element also has) and Q3 (only real lists get `[]`; associative keys, including numeric ones, are kept). JSON was rejected because it is undocumented (Q11) and a payments package should not depend on undocumented behavior. The encoder's output replaces the request body through a Guzzle request middleware while the original parameters are still passed to Laravel's HTTP client, so `Http::fake()` request assertions keep seeing typed values (`$request['amount'] === 10000`). This is why the two Guzzle/PSR packages stay.

**D4. Retry GET requests only.** Reason: Q1 and the first anti-goal. A 5xx or dropped connection on a POST does not tell us whether PayRex acted. `retries` and `retry_delay` keep their meaning but apply to GET only; retries now also cover connection failures.

**D5. Remove `getLastResponse()` and `ApiResponseMetadata`.** Reason: mutable state on a shared singleton. The one useful datum, the request ID, moves to `PayrexApiException::$requestId`, where support requests need it. For logging successful calls, consumers can listen to Laravel's `Illuminate\Http\Client\Events\ResponseReceived`.

**D6. No Laravel HTTP exceptions leak.** A connection failure throws `ApiConnectionException` (extends `PayrexException`), so `catch (PayrexException)` covers every failure the package can produce.

**D7. Typed errors.** `PayrexApiException::$errors` becomes a list of `ApiError` objects (`code` as an `ErrorCode` enum, `detail`, `parameter`). `ApiError` supports array access, so `$exception->errors[0]['detail']` keeps working. `errorsByParameter()` returns `array<string, list<string>>` for `ValidationException::withMessages()`.

**D8. Data objects keep the repo's pattern**: a constructor with promoted, named arguments and a static `from()` factory. Changes inside that pattern:

- A new abstract `DataObject` base holds the raw attributes, array access, JSON serialization and the `cast*` hydration helpers. `PayrexObject` (resources with an `id`) extends it. Small value objects (`Address`, `NextAction`, …) extend `DataObject` directly.
- Hydration never throws on a type mismatch: every field is read through a `cast*` helper that returns `null` (or `[]`) for missing or mistyped values and coerces numeric strings to `int`. The single exception is a resource without an `id`, which throws `InvalidArgumentException`.
- `id` is `string`, never null.
- Related objects: the `string|Customer|null` unions are replaced by two properties, `?Customer $customer` and `?string $customerId`. The ID property is filled from a bare string (Q5), the nested object's `id`, or the sibling `customer_id` key, in that order. The object property is filled when the value is an array and an ID can be found; a nested object without an `id` gets the sibling ID injected (Q4).
- Lists of nested resources (`lineItems`) skip a member that has no `id` rather than failing the whole response.
- Timestamps are `?CarbonImmutable` in UTC. `0` becomes `null` (Q6).
- Lists are never null: `paymentMethods`, `lineItems`, `events`, `components` default to `[]`. `metadata` is `array<string, string>` and defaults to `[]`. An app can loop over an empty list without a null check.
- Nested structures with a stable documented shape become value objects (section 7). Structures that vary by payment method stay raw arrays.
- Unknown enum values hydrate to `null`; the raw string stays reachable through array access. Never throw on an unknown enum value.

**D9. Rename `Enums\PaymentMethod` to `Enums\PaymentMethodType`.** Reason: `Data\PaymentMethod` is now a real resource, and two classes with the same short name force aliases in consumer code.

**D10. Typed event data.** `PayrexEvent` is generic (`@template-covariant TData of PayrexObject`); every event class declares its type with `@extends PayrexEvent<…>`, so `$event->data()` is typed for IDEs and PHPStan. Event state stays the raw payload array only (keeps events trivially serializable for queued listeners). New accessors: `id()`, `previousAttributes()`, `createdAt()`. Existing `data()`, `eventType()`, `isLiveMode()` are unchanged.

**D11. Test fake.** `Payrex::fake()` rebinds the internal transport to `Testing\PayrexFake`, which records requests and returns realistic default payloads from `stubs/`. Faking at the transport means resources, data objects, the facade, dependency injection and the billable trait all run for real. Assertions mirror Laravel's HTTP fake: `assertSent`, `assertNotSent`, `assertNothingSent`, `assertSentCount`.

**D12. One source of sample payloads.** `stubs/*.json` (derived from the real responses in `reference/api-samples/`) feed the fake and `Testing\WebhookPayload`, which in turn feeds `payrex:webhook-test`. The hand-built payload arrays in `WebhookTestCommand` are deleted.

**D13. Duplicate webhook guard.** `WebhookController` remembers each event ID in the application's default cache for 4 days (PayRex retries for up to 3) and answers a repeat with 200 without dispatching. If a listener throws, the ID is forgotten before the exception propagates, so PayRex's retry is processed. Config `payrex.webhook.deduplicate`, env `PAYREX_WEBHOOK_DEDUPLICATE`, default `true`. Reason: third anti-goal; the demo app had to hand-roll this. *See D37 for the current rules.*

**D14. Billable trait covers saved payment methods.** `HasPayrexCustomer` gains `createPayrexSetupIntent()`, `payrexPaymentMethods()`, `deletePayrexPaymentMethod()`, `createPayrexCustomerSession()` and `chargeWithPayrex()` (create a payment intent for the customer, then attach the saved method). All inject the model's customer ID.

**D15. `PayrexClient` takes its transport by injection.** Constructor: `(Transport $transport, string|array $webhookSecret = '', int $webhookTolerance = 300, string $publicKey = '')`. `PayrexClient::make(secretKey: …, baseUrl: …, …)` keeps v1's named parameters for manual construction. The empty-base-URL check lives in `HttpTransport`'s constructor; the empty-secret check is in `make()`, `withSecretKey()` and `HttpTransport::request()` (D22). An `@internal` `withTransport(Transport $transport): self` returns a copy on another transport; `Payrex::fake()` uses it with `Facade::swap()`.

**D16. Documentation style.** *Superseded by D41.* Every public method keeps a one-sentence docblock starting with a verb, as the existing code did. Resource methods carry `@throws PayrexException` (D21) and `@param` docblocks for array-typed named arguments.

**D17. Named arguments are the recommended call style; arrays stay.** *Superseded by D22 (2026-12-14): required arguments now come first and the array last, so v1 array calls break. Kept for the reasoning.* Every resource method that sends a request body takes `array $params = []` first, followed by one optional named parameter per documented PayRex parameter.

```php
// Recommended
Payrex::paymentIntents()->create(amount: 10000, paymentMethods: [PaymentMethodType::Card]);

// Still supported, exactly as in v1
Payrex::paymentIntents()->create(['amount' => 10000, 'payment_methods' => ['card']]);

// Both: the array carries a parameter the package does not know yet
Payrex::paymentIntents()->create(['brand_new_parameter' => 'x'], amount: 10000);
```

Why: named arguments give IDE completion, fail immediately on a misspelled name or a wrong type, and take enums and dates directly. Keeping the array first means no v1 call breaks and a new PayRex parameter never has to wait for a package release.

Rules:

- `$params` stays the first parameter after any ID and defaults to `[]`.
- Named parameters are camelCase, match the data object property names, and map to the API's snake_case keys through an explicit list in each method (no string conversion at runtime).
- Every named parameter is nullable and defaults to `null`, even when PayRex requires it, because the array may supply it instead. `null` means "not sent". PayRex's own `parameter_required` error reports a missing required parameter; the package does not duplicate that check.
- A named argument wins over the same key in the array.
- Types: scalars are typed (`?int`, `?string`). A parameter with an enum accepts the enum or a string (`RefundReason|string|null`), so a value PayRex adds later still works. A timestamp accepts `DateTimeInterface|int|null`. Nested structures (`paymentMethodOptions`, `lineItems`, `billingDetails`, `paymentSettings`, `components`, `metadata`) stay arrays, documented with array-shape docblocks.
- Callers must pass these parameters by name. Their order is not part of the public API.
- When PayRex adds a parameter, append a new optional named parameter. This is allowed in a minor release (classes are final and callers use names), and it is the one exception to the repo rule against adding optional parameters to existing signatures.

Scope: `create`, `update`, `capture` and `attach` on every resource that has them. Out of scope: `list()`, `paginate()`, `paymentMethods()` and the billable trait, which keep taking arrays.

Cost accepted: two ways to make every call, and each parameter is now listed in a signature as well as in the array-shape docblock.

**D18. Raw request escape hatch.** `Payrex::request(string $method, string $uri, array $params = []): RawResponse` calls an endpoint the package has no method for yet.

```php
$response = Payrex::request('POST', '/payment_links', ['amount' => 10000]);

$response['url'];              // any key of the decoded body
$response->toObject();         // PayrexObject: the typed class when the resource type is known, a generic one otherwise
$response->toCollection();     // PayrexCollection, for list endpoints
```

Why: PayRex added endpoints several times in six months, and without this a consumer has to rebuild authentication and encoding with Laravel's HTTP client until the package catches up. Stripe's PHP library has `rawRequest()` for the same reason. It does not replace typed methods: every endpoint in §4 still gets one.

Rules:

- It goes through the same `Transport` as everything else, so it gets authentication, the form encoder (enums and dates included), GET-only retries, the typed exceptions, and `Payrex::fake()`.
- It always returns `Data\RawResponse`, a `DataObject` over the decoded body. One return type means nothing branches on the shape of an unknown response, and a successful response never throws by itself: an empty body is an empty `RawResponse`.
- `toObject()` uses the resource map, so a new action on an existing resource (`POST /payment_intents/:id/something`) yields a real `PaymentIntent`. It throws `InvalidArgumentException` when the body has no `id`, because the caller asked for a resource and the body is not one.
- `toCollection()` returns a `PayrexCollection` whose item class is resolved from the first item's `resource` (PayRex lists are homogeneous); unknown types give generic `PayrexObject` items.
- The URI must be a path. `HttpTransport` rejects any URI that contains `://` or starts with `//` with `InvalidArgumentException('PayRex request paths must be relative to the API base URL.')`. Verified: Laravel's HTTP client ignores the base URL for an absolute URL and would send the secret key to that host. The check lives in the transport so it covers every request, not only raw ones.

**D19. Webhook configuration follow-ups (2026-11-15, from the docs audit).** `payrex.webhook.middleware` (array, default `[]`) runs before `VerifyWebhookSignature` on the built-in route, so throttling, logging and tenancy need no custom route. An empty secret throws `WebhookVerificationException::emptySecret()` from the middleware (reported, 500) instead of a silent 403; a missing header is still checked first and answered 403, so stray requests do not create reports. `constructEvent()` takes `?int $tolerance = null` and falls back to `payrex.webhook.tolerance` via a new `PayrexClient` constructor/`make()` argument `webhookTolerance`. `WebhookController` and `VerifyWebhookSignature` are consumer-facing as route targets. Migration stub keeps no `down()` (Spatie guideline).

**D20. Follow-ups from the second docs audit (2026-11-15).**

- `BillingDetailsCollection` enum: the last fixed-value option without one. Accepted as `BillingDetailsCollection|string|null`, cast on `CheckoutSession` and `BillingStatement` (breaking for `=== 'always'` comparisons).
- The `setupFutureUsage` named argument is removed (it never shipped). PayRex does not document what the option does, so it stays reachable only through the parameter array; the `BillingStatement::$setupFutureUsage` property from v1 stays.
- `PayrexCollection::first()` / `last()`, for manual cursor paging without reaching into the readonly `$data` (`end($collection->data)` throws).
- `HasPayrexCustomer::createOrGetPayrexCustomer()`, and `CustomerAlreadyCreatedException` / `CustomerNotCreatedException` (both `LogicException`, so existing catches keep working).
- `VerifyWebhookSignature::resolveSecretUsing(?Closure)`: per-request secrets (multi-tenant) run through the package's route, controller and duplicate guard instead of a hand-copied `constructEvent()` controller. A static resolver follows Laravel's own pattern (`ResetPassword::createUrlUsing()`).
- PHPStan runs at level max. Decoded JSON is typed `array<array-key, mixed>` (a JSON object can decode to integer keys); config values are read with type checks that accept `.env` strings.
- Kept on purpose: every named argument stays nullable with the array first (D17), and list properties (`paymentMethods`, `events`) stay `list<string>` because enum lists would drop values PayRex adds later.

**D21. Pre-release audit fixes (2026-11-16).**

- `PayrexCursorPaginator` no longer reverses a previous page (Q16).
- D13 is refined: the duplicate guard has two states. An event ID is `processing` for 5 minutes while listeners run and `handled` for 4 days only after they finish; `processing` is answered with 409 so PayRex retries. Reason: marking an event handled before dispatch lost the event when the process died mid-listener (timeout, memory limit, deploy), which is worse than running a listener twice.
- *Narrowed by D59.* Resource paths are built by `ApiResource::path()`, which URL-encodes each segment and throws `InvalidArgumentException` for an empty one, `.` or `..`. Reason: an ID from user input could reach another endpoint (`delete('cus_A/payment_methods/pm_B')`).
- New public `Exceptions\UnexpectedResponseException` (extends `PayrexException`, carries `$body`), thrown by `ApiResource::hydrate()` when a 2xx body has no `id`. D6 now holds for that case too. `PayrexObject::from()` itself still throws `InvalidArgumentException`, so `RawResponse::toObject()` (D18) and event `data()` are unchanged.
- `@throws PayrexException` on every method that sends a request; commands catch `PayrexException`.
- `Transport\RequestGuard` (`@internal`) holds the method and path rules for `HttpTransport` and `PayrexFake`. The path rule looks only at the part before `?`.
- `HttpTransport` sets `Content-Length` to the encoded body's length and calls `get($uri)` without a query option when there are no parameters, so a query string in the URI survives.
- Parameter array shapes accept the enums and dates D1 promises.
- Smaller decisions of the same day:
  - `HasPayrexCustomer` is analysed by PHPStan through `tests/Models/`; its parameter arrays carry the resource shapes, attributes are read with type checks, and an empty customer ID column means no customer.
  - *Superseded by D38.* `chargeWithPayrex()` cancels the intent it created when attach throws, then rethrows the attach exception. Chosen over a new exception that carries the intent ID: the caller gets the failure PayRex reported, nothing is left open, and a retry starts clean. The cancel goes through `rescue()`, so its own failure is reported but never replaces the original exception.
  - `InstallmentType` stays. It never shipped in a tag, but it is the documented value of `payment_method_options.bdo_installment.installment_types` (keys verified during the docs revamp), so the payment intent docblocks now reference it.
  - A secret resolver that returns `null` is a 403 (no secret for this request, such as an unknown tenant); `''` stays the reported configuration error. Same reasoning as the missing-header check in D19: stray requests must not create reports.
  - `payrex:webhook-test` uses `ConfirmableTrait`; `payrex:webhook-create` takes `--url`, `--events`, `--description`.
  - `update-changelog.yml` checks out and commits to `github.event.release.target_commitish`, so a release from another branch updates the changelog of that branch.
  - A GET keeps a query string given in the URI together with parameters; `PayrexFake` records such a query string as parameters.
  - Also added or changed: `HasPayrexCustomer::ensurePayrexCustomerId()`; `PayrexCollection::collect()`; `Payment::$pageSession` is `array` (no exception left to "arrays are never null"); GET booleans are sent as `true`/`false`; a fake response closure may return `null` for the default payload and anything else that is not a payload throws; `WebhookPayload::make()` derives its adjustments after applying overrides; the empty-secret-key message names `PAYREX_SECRET_KEY`.

**D22. Required arguments first, the parameter array last (2026-12-14).** This supersedes D17 and the array-first part of D1.

```php
Payrex::paymentIntents()->create(10000, description: 'Order 1001');
Payrex::paymentIntents()->capture($id, $order->total);
Payrex::refunds()->create($paymentId, 5000, RefundReason::RequestedByCustomer);
Payrex::paymentIntents()->create(10000, params: ['brand_new_parameter' => 'x']);
```

Why: D17 made every argument nullable so v1 arrays kept working. As a result the signatures could not say what PayRex requires, a forgotten `amount` failed at PayRex with `parameter_required` instead of in the IDE, and every call had two styles. The demo and the docs only used named arguments, and the package has no 2.x users yet.

Rules:

- The parameters PayRex marks required come first, typed and non-null, in the order a reader thinks of them (`paymentId, amount, reason`). The required sets come from PayRex's API reference, read on 2026-12-14 (Q17 blocked live probes). Exceptions: `currency` stays optional because the package sends `PHP` (D58). `payment_id` on refund create is required although the reference omits it. `payment_settings` on billing statement update stays optional because a live update without it succeeded.
- Optional parameters follow as nullable named arguments defaulting to `null`; `null` means "not sent". Enums accept the enum or a string; timestamps accept `DateTimeInterface|int`.
- `array $params = []` comes last and carries any parameter that has no argument yet. Named values win over the same key. `paginate()` alone has `array $options = []` after it.
- `list()` takes `limit`, `before`, `after` and the filters PayRex documents (customers: `email`, `name`, `metadata`; webhooks: `url`, `description`). `paginate()` takes `perPage` and the same filters. `customers()->paymentMethods()` and `payoutTransactions()->list()` take the ID, then `limit`, `before`, `after`. The `HasList` trait is gone; `ApiResource::requestList()` and `requestPage()` do the work, so each list method is typed without `@method` overrides and without a `@phpstan-ignore`.
- When PayRex adds a parameter, add a nullable named argument right before `$params`. Callers pass `params:` by name, which the docs always do.
- `NamedArgumentsTest` enforces the order on every resource.

The same round added these helpers, each answering a finding of the audit:

- `CheckoutSession::redirect()` returns `Http\PayrexRedirect` (`Responsable`): a 303 redirect, or 409 with `X-Inertia-Location` for an Inertia visit (the protocol `Inertia::location()` uses), because `redirect()->away()` fails inside an Inertia visit. A method rather than `Responsable` on the data object, because Laravel's router checks `Responsable` before `JsonSerializable`, so returning a session as JSON from a controller would start redirecting.
- `retrieveByClientSecret()` on payment intents and setup intents derives the ID from the secret, retrieves the intent and compares the secrets with `hash_equals()`. On a mismatch it throws `InvalidClientSecretException` (a `PayrexException`). A return page that only cut the ID out of the query string showed any intent to anyone who guessed an ID.
- `PayrexClient::withSecretKey()` copies the client onto `Transport::withSecretKey()`. `PayrexFake::withSecretKey()` records into the original fake and sets the key that `RecordedRequest::secretKey()` returns, so tenant code is testable. Clients built with `make()` stay outside the fake.
- An empty secret key no longer fails at construction. `HttpTransport::request()` throws `MissingSecretKeyException`, a `RuntimeException` and deliberately not a `PayrexException`, so a misconfiguration is reported instead of being caught as a failed payment (Laravel's `MissingAppKeyException` does the same). `constructEvent()` and the webhook route now work in an app that only receives webhooks.
- `assertSent()` and `assertNotSent()` take a closure or a key such as `'POST refunds'`, plus expected parameters, matched by `RecordedRequest::hasParams()`: dot paths, values normalized like a request, `null` for "not sent", whole-array match for array values. A failure lists the requests that were sent, without secret keys.
- `Testing\InteractsWithPayrex::postPayrexWebhook()` signs and posts an event to the package route. When no secret is configured it configures a test secret and rebuilds the middleware singleton.
- `HasPayrexCustomer` takes named arguments and calls `ensurePayrexCustomerId()` itself in `createPayrexSetupIntent()` and `createPayrexCustomerSession()`. `payrexPaymentMethods()` returns an empty collection for a model without a customer, as Cashier does. `chargeWithPayrex()` and `deletePayrexPaymentMethod()` still require a customer. A missing name or email throws `InvalidArgumentException` before any request. New static `findByPayrexCustomerId()` for webhook listeners.
- `payrex.webhook.enabled` defaults to on when `PAYREX_WEBHOOK_SECRET` is set. Forgetting `PAYREX_WEBHOOK_ENABLED=true` gave a silent 404 that PayRex kept retrying. An app with its own route sets it to `false`. *Superseded by D56.*
- `PayrexEvent::dispatchWebhook()` lost `@internal`; the docs tell consumers with their own controller to call it.
- An error body without a message names the status: `PayRex returned HTTP 502 without an error message.`

Considered and rejected: a fluent builder per request (a §2 non-goal); making the checkout session itself `Responsable` (see above); auto-paging iterators (removed from v1 on purpose); `PayrexClient::forAccount()` with several configured accounts (more config surface than the per-tenant case needs).

**D23. `lazy()` iterates every page, reversing D22's rejection of auto-paging iterators.** Customers, checkout sessions, billing statements, webhooks and `payoutTransactions()->lazy($payoutId)` return a `LazyCollection<int, T>`, the shape of Eloquent's `lazy()`:

```php
Payrex::payoutTransactions()->lazy($payoutId)->sum(fn (PayoutTransaction $transaction) => $transaction->netAmount);
```

Why: D22 rejected it because v1 had removed `autoPaginate()`. That change removed a paginator closure stored inside `PayrexCollection`, a readonly data object; it gave no reason against iterating pages as such. Meanwhile the package needed it itself (`payrex:webhook-list` hand-rolled a `do { list(after: …) } while ($page->hasMore)` loop) and the pagination guide taught consumers the same loop. Payout reconciliation is the main use.

Rules:

- Implemented once, as `ApiResource::requestLazy()`: a generator over `requestList()`. Nothing is stored in a data object.
- Signature: `int $chunkSize = 100` (the page size; like `perPage`, an int with a default rather than a nullable), then the filters of `list()`, then `$params`. `NamedArgumentsTest` exempts `chunkSize` as it exempts `perPage`. A chunk size below 1 throws `InvalidArgumentException` at the call, as Eloquent's does.
- No request is sent until iteration starts, and each page only when iteration reaches it, so `first()` and `take()` stop early. A failed request is thrown during iteration, which the docblocks say. GET retries apply to each page.
- Each next page is requested with `after` set to the last ID of the page before. An `after` in `$params` sets where the first page starts.
- Items are yielded one at a time, not with `yield from`, so keys run 0, 1, 2… across pages; `yield from` would restart them at 0 on each page and `all()` would keep only the last page.
- A page with `has_more: true` whose last ID is missing or equal to the cursor just sent throws `UnexpectedResponseException::forStalledList()`, so a broken page, or a fake list override of `['has_more' => true]` (which sets the list's flag, D24, and answers every page with the same sample item), cannot request the same page forever.
- `customers()->paymentMethods()` has no `lazy()` and no `paginate()`: a customer's saved methods fit in one page. `lazyPaymentMethods()` and `paginatePaymentMethods()` were added later against this rule, and are gone again.

**D24. The fake answers like PayRex where code depends on the answer, and assertions compare what PayRex receives.** Each point was found with a runtime probe:

- **Relations follow the request.** A sent `<name>_id` fills the `<name>` relation of the answer when the sample's object for it has an `id`: it takes the sent ID and keeps its other fields. An object PayRex sends without an ID (a checkout session's `customer`, identified by its `customer_id`) and a bare or null relation are left alone; the sibling `<name>_id`, echoed when the sample has it, carries the ID there. Before, `paymentIntents()->create(5000, customerId: 'cus_mine')` answered with the sample's `cus_xxxxx`, and an ownership check such as `$intent->customerId === $user->payrexCustomerId()` failed under the fake only. A request that creates something without a `customer_id` gets `null` for `customer` and `customer_id`, as PayRex answers for a guest. The sample still decides which fields exist; the fake never invents one. The payment intent of a checkout session also takes the sent `metadata`, `payment_methods`, `currency` and customer, because PayRex copies them and a listener finds its order through that metadata.
- **`has_more` belongs to the list.** In a list route's override without a `data` array, `has_more` sets the list's flag; the rest is the items when it is a list of arrays (`[['id' => 'cus_1'], ['id' => 'cus_2'], 'has_more' => true]`) and merges over the one item otherwise. No PayRex resource has a `has_more` attribute, so there is nothing to collide with. Before, it merged into the item and `nextPageUrl()` was null; until the review round, items beside it were merged into the one sample item and lost.
- **Assertions compare wire text.** `RecordedRequest::hasParams()` and `hasExactParams()` compare scalars with `FormEncoder::stringify()`, the rule the request body uses, so `7` matches `'7'` and `true` matches `'true'`, while `1` and `true` stay different (`'1'` against `'true'`) and `'07'` does not match `7`. Arrays still compare key by key and list order still counts. Closures given to `assertSent()` receive the recorded values with their PHP types. Before, `metadata: ['order_id' => $order->id]` failed an assertion on `'1042'` although PayRex receives the same body.
- **Typed `data()` without `resource`.** `PayrexEvent::data()` takes the class from `data.resource` and, when that is missing or unknown, from the resource of the type the event class is dispatched for (`PaymentIntentSucceeded` → `payment_intent.succeeded` → `PaymentIntent`), so the class matches the event's `@extends` even without a `type` in the payload. Only `WebhookReceived`, which takes every type, reads the payload's `type`. Real deliveries carry `resource` and a matching `type`; payloads written by hand in tests often carry neither.
- **One clock.** Signature age and the test signer read `CarbonImmutable::now()`, so `$this->travel()` and `Carbon::setTestNow()` apply to both. Cost: a test that signs with raw `time()` and travels sees the gap; the package's helpers do not.
- **Mocking points to the fake.** The facade's `shouldReceive()`, `expects()`, `spy()` and `partialMock()` throw a `LogicException` naming `Payrex::fake()`, instead of Mockery's message about final classes. The client stays final, like every concrete class.

**D25. One class owns the deduplication mark of a webhook.** *Superseded by D37: with the queue job gone, the controller is the only user.* `Support\WebhookDeduplication` (`@internal`) claims, renews, completes and releases the cache mark of an event. `WebhookController` and `ProcessWebhook` used to do this separately and guarded it differently, which caused three bugs found in the audit of 2026-12-22, each reproduced before it was fixed:

- **A cache failure while saving `handled` is reported, not thrown.** The listeners have finished by then, so an exception made PayRex or the queue run them again: the third anti-goal. The `processing` mark stays until it expires.
- **A delivery removes its own mark only.** Each delivery has a token. One that outlived `processing_ttl` and then failed used to remove the `handled` mark of the delivery that replaced it. The job checked the token; the controller did not.
- **Releasing never throws.** `ProcessWebhook::failed()` read the cache unguarded, so `WebhookFailed` was not dispatched while the cache was down.

Rules around it:

- A claim that fails because the cache is down does throw: nothing has run yet, so a retry is what we want.
- The execution lock stays in `ProcessWebhook`, its only user. It lasts for the job's `$timeout` plus 15 seconds, at least 45 seconds, and never longer than `processing_ttl`. A job with `$timeout = 0` has no limit, so its lock lasts for `processing_ttl`.
- While another worker holds the lock, a queued job is released for 20 seconds. A job without a queue to go back to (the sync driver, or `handle()` called directly) throws.

**D26. Added after D24 without a decision record.** Listed here on 2026-12-22 so this document matches the code. The first four have a reason in the code or the changelog; none was found for the last three.

- **Queued webhooks.** *Removed by D36.* `payrex.webhook.queue` runs the listeners in `Jobs\ProcessWebhook` and answers PayRex at once. Listeners stay synchronous inside the job, so a failure retries the whole event under one mark.
- **`WebhookEndpoint` hides its signing secret** everywhere: only `secretKey()` returns it (D46).
- **Request bodies use Laravel's `withBody()`** instead of the Guzzle middleware of D3, so the package has no direct Guzzle or PSR-7 dependency.
- **Status predicates** (`isPaid()`, `canBeCaptured()`, `refundableAmount()`, …) keep rules such as "PayRex sets `refunded` on a partial refund too" in one place.
- **Fluent builders** for checkout sessions and payment intents, against D22's rejection. They call the resource methods and hold no request logic. `forCustomer()` creates the customer only when `create()` runs, with the builder's own client.
- **`payrex:install`**, from package-tools.
- **`down()` in the migration stub**, which the docs revamp had dropped.

**D27. Parameters never fall back to JSON text.** `FormEncoder` sends a `Stringable` as text, but refuses one that is also `Arrayable`. A `Collection` or an Eloquent model converts to text as JSON, so `params: ['customer_id' => $user]` sent the user's name and email to PayRex.

**D28. `billingStatements()->send()` says when the email is out.** PayRex answers with an empty body, so the method retrieves the statement to return it. When that request fails, it throws `UnexpectedResponseException::forSentBillingStatement()` with the original exception as the previous one, because a plain API exception reads as "not sent" and invites a second email.

**D29. A copied model has no PayRex customer.** `HasPayrexCustomer` overrides `replicate()` to leave the customer ID column out. Eloquent copies every column, so a copy of a user or team listed the original's saved payment methods, charged its customer, and could delete that customer in PayRex. A `replicating` listener was tried and rejected: it does not run in `replicateQuietly()` or under `Event::fake()`. Cost: a model with its own `replicate()` skips the guard, and another trait that defines `replicate()` conflicts with this one.

**D30. An amount is a whole number of centavos, and one with a decimal point is refused.** `FormEncoder` applies this to every `amount` and `unit_price` outside `metadata`, so it covers `lineItems`, `params:` and `Payrex::request()` as well as named arguments. `Payrex::paymentIntent()` and `item()` apply it at once, through the same `Amount::centavos()`. The methods that take an amount type it `int|float` only so that a float reaches the rule. With `int`, PHP converts the value first when the calling file has no `strict_types`, and always for `Payrex::paymentIntent()`, which goes through Laravel's `Facade`: a total of `2999.50` pesos was charged as `2999` centavos (₱29.99). Whole floats are refused too, because `3000.0` is what a float cast makes of ₱3,000.00. Cost: `round($total * 100)` needs `(int)`; PHPStan reports a float for `Payrex::paymentIntent()` only, because for the other methods it adds the native type to the docblock's `int`; a new parameter that holds an amount has to be added to `FormEncoder::AMOUNTS`; and a whole number of pesos still looks like centavos when it comes from an integer column, or from a `decimal` one on SQLite. The docs, the README and the Boost files therefore store totals in centavos (D45), and recommend the cast `'total' => 'decimal:2'` to an app that stores pesos, which gives every total a decimal point. A `quantity` goes through the same steps with `Integer::quantity()`, because `2.5` was sent as `2`. There a whole `2.0` or `'2.00'` is accepted and sent as `2`: it has only one meaning. The checkout builder's `lineItems()` still takes integers only, for amounts and quantities.

**D31. An empty list is refused, and an empty group of fields is left out.** A form request cannot send an empty list, so `paymentMethods: []` disappeared from the request and PayRex allowed every payment method. `FormEncoder` throws for it. An empty `metadata`, or an empty array under a key in `FormEncoder::FIELD_GROUPS`, such as `address`, only means that nothing was filled in, so it is left out as before; refusing it would break creating a customer without an address. `CardOptions::make()`, `BdoInstallmentOptions::make()`, `PaymentSettings::make()` and `bdoInstallment()` default their lists to `null`, so that a `[]` you pass reaches the encoder. A parameter in `FormEncoder::LISTS` is always sent as a list, so `allowedBins: ['visa' => '411111']` sends `allowed_bins[]` and not `allowed_bins[visa]`. Cost: a new PayRex parameter that is a group of fields has to be added to `FIELD_GROUPS`, and a new list to `LISTS`.

**D32. Requests that create a customer at the same time use the same one.** `HasPayrexCustomer` saves a new customer ID with an update that only succeeds while the column still has the value the model read. The request that loses reads the saved ID with `lockForUpdate()`, because a plain read inside a MySQL transaction returns the old value. It then deletes its own extra customer in PayRex and throws `CustomerAlreadyCreatedException`, which `createOrGetPayrexCustomer()` and `ensurePayrexCustomerId()` catch to return the saved customer. A cache lock was rejected: it needs a cache store that all servers share. When the row is gone, the new customer is deleted as well, and a `RuntimeException` says that its ID was not saved. Cost: when a customer cannot be deleted, the failure is reported and the customer stays in PayRex, unused.

**D33. A queued webhook reads its retry settings from the queue payload.** *Removed with the job by D36.* Laravel writes the backoff and timeout it will use to the payload. `ProcessWebhook` reads them there when it sets how long its cache marks last, instead of reading its own properties, which missed a `backoff()` method or an attribute. `failed()` accepts `null`, which Laravel passes when a job is failed without an exception.

**D34. Secrets are not arguments of vendor methods.** `HttpTransport` adds the `Authorization` header in `beforeSending()`. `withBasicAuth()` puts the key in the request options, which are arguments of Guzzle's methods, so the key was in the stack trace of every failed connection when PHP keeps arguments in traces (`zend.exception_ignore_args`, off without a `php.ini`). `Payrex::constructEvent()` and `Payrex::withSecretKey()` are real static methods on the facade for the same reason: `__callStatic()` has no `#[SensitiveParameter]`. Two more ways to the header were closed on 2026-12-24. `ApiConnectionException` has no `previous`, because Laravel's exception holds the request and a dump of it showed the key; the message has the cURL error. The response is a `#[SensitiveParameter]` of `HttpTransport::handleResponse()`, which throws the exception of every error answer.

D35 to D44 come from an audit on 2026-12-23. 1.0 was not tagged yet, so removing public API broke nobody.

**D35. Two money methods.** *Superseded by D45: both are gone.* `Payrex::toCentavos()` and `Payrex::toDecimal()` stay: every app needs them to send a price and to compare what PayRex charged with a decimal column, and both go wrong when written by hand (`(int) (19.99 * 100)` is `1998`). `formatAmount()`, `formatAmountUsing()`, `toMajor()` and the 22 `formatted…()` methods of the data objects are removed. Laravel's `Number::currency($amount / 100, 'PHP')` shows an amount, and how an amount looks is up to the app. `Support\Amount` is `@internal`. `toCentavos()` refuses a third decimal, a negative number, and more than 10 trillion pesos, above which a float cannot tell one centavo from the next. Cost: 25 methods to add back if users ask for them.

**D36. The package has no queue job; a slow listener implements `ShouldQueue`.** `Jobs\ProcessWebhook` ran all listeners of an event in one job. When one of them failed, all of them ran again, and the job needed a lock, an owner token, a backoff and Horizon code of its own. Laravel already queues, retries and reports one listener. Removed with it: `payrex.webhook.queue`, `queue_connection`, `job`, and `WebhookFailed::$attempt`, which was always 1 without the job. Cost: an app that wants every listener on the queue adds `ShouldQueue` to each. A queued listener that failed for good is run again with `queue:retry`, because PayRex got its 200 and a resent webhook counts as handled; the docs say so.

**D37. `WebhookController` keeps the marks of handled events itself.** The rules of D21 and D25 stand: `processing` while the listeners run, `handled` after, a claim that fails throws, and once the listeners have finished a cache failure is only reported. Dropped: the owner token, so a delivery that runs longer than 5 minutes and then fails can remove the mark of a later delivery, and that event is handled once more. Listeners have to be safe to run twice anyway. `deduplication_ttl` and `processing_ttl` are constants now (4 days and 5 minutes), because PayRex's retry window decides them, not the app. Turning `deduplicate` off uses Laravel's `null` cache store. A payload needs a text `type` and `data`; one of the two used to be enough. Cost: two settings to add back.

**D38. `chargeWithPayrex()` says whether the customer was charged.** PayRex refuses a charge with a 400, 404 or 422: the trait cancels the new payment intent and rethrows the error, and the customer was not charged. Any other failure of the charge, such as a timeout or a 5xx, throws `ChargeUnconfirmedException`, which carries the payment intent to retrieve before charging again. Before, the timeout reached the caller without the ID of the payment intent, so nobody could look the charge up. An exception from creating the payment intent is passed on as it is: nothing was charged yet. Cost: one more exception class.

**D39. Retries are Laravel's `retry()` with a fixed delay.** The exponential backoff, the jitter and the `Retry-After` header are gone, and with them `RateLimitException::$retryAfter`. PayRex documents no such header and none was seen in a response. `retries` is 0 by default and covers only `GET` requests. Cost: reading one header again if PayRex starts to send it.

**D40. A setting that cannot be right throws.** `PAYREX_RETRIES=three` or `PAYREX_WEBHOOK_DEDUPLICATE=maybe` used to mean the default without a word. The service provider now throws an `InvalidArgumentException` that names the key. An empty setting still means the default.

**D41. A docblock says something the signature does not.** A unit, a rule, a reason, an example or an array shape. About 200 docblocks that repeated the method name are gone. Resource methods keep their sentence, because their docblock exists anyway for `@throws PayrexException`. This is also what the Spatie guidelines say.

**D42. PHPStan checks the documented examples.** `tests/Unit/DocumentedExamplesTest.php` writes every PHP example of the README and the Boost files to a file and runs PHPStan over them. It replaces a parser of about 300 lines in `BoostFilesTest`, which followed return types itself. Cost: the test takes about 3.5 seconds, and `README.md` now starts the CI tests.

**D43. No enum for a parameter with one documented value.** `SubmitType` had one case, `pay`, which is also PayRex's default. `submitType` is a string.

**D44. No `forOrder()` on the checkout builder (decided 2026-12-24).** The idea was a builder method that keeps one open session per order: it would read and write the order's `checkout_session_id`, reuse an open session, expire it when the items changed, and throw when the order is paid. Not built: the controller in the Checkout Sessions guide already does this, no user asked for it, adding it after 1.0 breaks nobody while removing it would, and what PayRex answers when a session that was just paid is expired is undocumented and was not tested. The guide and the Boost skill expire a session whose total differs from the order's instead. The Elements controllers in the guide and the skill update the payment intent's amount in the same case.

D45 to D51 come from an audit on 2026-12-24, also before 1.0.

**D45. No money helpers.** `Payrex::toCentavos()` and `Payrex::toDecimal()` are gone. An app that stores its totals in centavos, in an integer column, has nothing to convert, and the docs, the README, the Boost files and the demo now do that. An app that stores pesos sends `(int) round($total * 100)` and compares with `amountReceived / 100`. That was exact for every price from ₱0.01 to ₱999.99 and for 200,000 random amounts up to PayRex's maximum. `toCentavos()` threw on a third decimal, which a price with VAT often has, so a checkout could pass its tests and then fail for a customer. `FormEncoder` still refuses an amount with a decimal point (D30), and its message says `(int) round($pesos * 100)`. Cost: someone who leaves out `round()` can be one centavo short, and nothing in the package can see that.

**D46. A secret is held in PHP's `SensitiveParameterValue`.** `HttpTransport`, `PayrexClient`, `VerifyWebhookSignature`, `WebhookEndpoint`, `PayrexFake` and `RecordedRequest` hold theirs that way. It stays hidden in every dump, in `var_export()` and in an `(array)` cast, and it cannot be serialized, so a queued job with a client in it fails when it is dispatched instead of writing the key to the `jobs` table. It replaces nine `__debugInfo()` methods, `Support\DumpRedactor` and the file that registered it through Composer, which hid the key on a screen only. `tests/Unit/SecretsTest.php` exports every holder in every way and looks for the secret. `WebhookEndpoint` also takes the secret out of its raw attributes, and `secretKey()` returns it. `PayrexFake` holds the key this way even when there is none, so that queueing a resource fails in a test as it does in production. Cost: a webhook endpoint cannot be queued or cached. Not covered: PayRex's raw answer in `RawResponse` and in `UnexpectedResponseException::$body`.

**D47. A base URL needs its scheme.** `HttpTransport` refuses one without `https://` or `http://`. cURL takes `api.payrexhq.com` as plain HTTP, and the secret key would leave unencrypted. `http://` stays possible for a local mock server. The transport also refuses a negative timeout or retry setting, because `PayrexClient::make()` does not go through the config checks of D40.

**D48. The package checks only what PayRex cannot tell you.** A decimal point in an amount, an empty list, a model inside the parameters: these change the request without an error, so the package refuses them. A rule PayRex enforces, such as the minimum amount, is left to PayRex's error, which stays right when the rule changes. The amount checks of the payment intent builder and `chargeWithPayrex()` are gone for this reason. The checks for a capture of 0, a quantity of 0 and a blank item name stay until PayRex's answer to them is known.

**D49. `findByPayrexCustomerId()` finds a soft-deleted model when there is no active one.** A payment can arrive after its customer deleted the account, and it needs an owner. Cashier finds deleted models too. The column is not unique, so an active model with the same ID comes first.

**D50. A public method does more than the line it replaces.** Removed: `toCentavos()`, `toDecimal()`, `label()`, `last4()`, `brand()`, `isWallet()`, `nextActionUrl()`, `isManualCapture()`, `isPastExpiration()`, `isRefundable()`, `previousAttribute()`, `hasPreviousAttribute()`, `installmentTypes()`, `expiresIn()`, `submitType()`, `automaticCapture()`, `cardCaptureType()`, `withParams()` and `@payrexScripts`. Each repeated a property, a comparison, or one line of Laravel or HTML. `isRefundable()` was also wrong for QR Ph. Most predicates that stay hold a rule of PayRex that is easy to get wrong, such as `refunded` being `true` for a partial refund. A few are plain shortcuts, kept because they read well next to those: `Payment::paymentMethodType()`, `card()` and `qrph()`, `PaymentMethod::isCard()`, and `PayoutTransaction::isPayment()`, `isRefund()` and `isAdjustment()`. They are no reason to add another. Cost: adding one back is a minor release.

**D51. The Boost guideline has only the rules that cost money.** Boost loads it into every AI session of the app, so it is 1 KB: amounts in centavos, webhooks instead of the success page, one open payment per order, no idempotency keys, and the fake. `SKILL.md` has the rules every request needs, and a file in `references/` per topic, which an assistant reads only for that topic. Cashier's skill has the same layout.

The decisions from D52 on come from an audit on 2026-12-25, also before 1.0.

**D52. `capture()` takes its amount.** PayRex requires it, and D22 makes a required parameter non-null. Without an amount, the method looked the payment intent up and captured everything held, so a variable that was `null` by mistake captured the whole hold. PayRex allows one capture per intent, so only a refund could undo it. Capturing everything is now visible in the code: the documents pass the order's total, which the listener has compared with `amountCapturable` already. Cost: `amountCapturable` is nullable, so PHPStan asks an app that passes it to handle `null`.

**D53. `refunds()->full()` always retrieves the payment.** It trusted a `Payment` it was given, and asked for too much when part of the payment had been refunded since. Cost: one request more for a caller that had just retrieved the payment.

**D54. No `retrieve()` for a line item.** PayRex's API reference has only `POST`, `PUT` and `DELETE` for one, no live test of ours ever called the `GET`, and another package removed it because PayRex answered 404. PayRex's own SDKs do have it. A statement's `lineItems` hold the same data. Cost: adding it back when PayRex documents the route.

**D55. `canBeFinalized()` looks for a line item and a due date.** PayRex's guide asks for both before a statement can be finalized. This rests on the guide and on what another package saw, not on a live test of ours. Cost: a statement without line items in the response counts as one that has none.

**D56. The webhook route is on unless the app turns it off.** It used to exist only with a webhook secret (D22). `php artisan route:cache` in a build without secrets, such as a Docker build, then cached no webhook route: PayRex got a 404 for every payment, and nothing was logged. Without a secret the route now answers 500 and reports `MissingWebhookSecretException`. Cashier registers its route by default as well. Cost: an app without webhooks has a route it does not use. Until that app sets `PAYREX_WEBHOOK_ENABLED=false`, anybody can cause a reported 500 with a made-up signature header.

**D57. Connecting may take 10 seconds.** `connect_timeout` was 30 seconds, the same as `timeout`, so it never ended anything: with PayRex out of reach, every request held a worker for 30 seconds. Laravel's own default is 10. Cost: an app on a slow network may have to raise it.

**D58. No currency setting.** PayRex accepts only `PHP`, so `PAYREX_CURRENCY` had one valid value. `defaultCurrency()` and the builders' `currency()` went with it. The `currency:` argument stays, and `PHP` is sent when it is left out. The argument is still `?string = null` in the signature, because a default of `'PHP'` would win over `params: ['currency' => …]`. A builder holds the currency from the start, so `toArray()` shows what `create()` sends. Cost: when PayRex adds a currency, an app passes it on each call until a setting comes back, which breaks nobody.

**D59. An ID holds only letters, digits, `_` and `-`.** `ApiResource::path()` refuses anything else, instead of encoding it. PayRex's IDs, such as `pi_SJuGtXXC3XNRWpW3W1zQKiLWf67ZC4sX` in its docs, hold nothing else, so any other value is a mistake or an attempt to reach another endpoint. The path given to `Payrex::request()` follows the same rule for each segment. A value with other characters, such as an email address, goes in `$params`. Cost: if PayRex starts to use another character in its IDs, the pattern has to change first.

**D60. Artisan creates, lists and tests webhook endpoints, and nothing else.** `payrex:webhook-update`, `-toggle` and `-delete` were 426 lines for something an app does once in a while, and PayRex's dashboard and `Payrex::webhooks()` do it too. `create` stays, because it preselects the events the app listens to and prints the line for `.env`. Cost: changing a tunnel's URL takes the dashboard or a line in `php artisan tinker`.

**D61. `ensurePayrexCustomerId()` takes no arguments.** It took the eight arguments of `createAsPayrexCustomer()` and ignored them for a model that already had a customer. Cost: an app that sets a field when it creates the customer calls `createOrGetPayrexCustomer(…)->id`, which requests the customer when there is one.

**D62. The static factories of the exceptions are `@internal`.** They hold the messages, and only the package calls them. An app that needs an exception in a test uses `PayrexFake::error()` or `new`. Cost: none known.

## 7. Data objects

`?T` means nullable. "list" means `list<…>`, never null.

**Resources** (extend `PayrexObject`; all have `id: string`, `resource: ?string`, `livemode: ?bool`, `metadata: array<string,string>`, `createdAt`, `updatedAt: ?CarbonImmutable`)

| Class | Properties beyond the base |
|---|---|
| `PaymentIntent` | `amount`, `amountReceived`, `amountCapturable: ?int`; `clientSecret`, `currency`, `description`, `statementDescriptor`, `paymentMethodId`, `returnUrl: ?string`; `status: ?PaymentIntentStatus`; `paymentMethods: list<string>`; `lastPaymentError: ?PaymentError`; `nextAction: ?NextAction`; `paymentMethodOptions: ?PaymentMethodOptions`; `captureBeforeAt: ?CarbonImmutable`; `latestPayment: ?Payment`, `latestPaymentId: ?string`; `customer: ?Customer`, `customerId: ?string` |
| `Payment` | `amount`, `amountRefunded`, `fee`, `netAmount: ?int`; `currency`, `description`, `paymentIntentId: ?string`; `status: ?PaymentStatus`; `origin: ?PaymentOrigin`; `refunded: ?bool`; `consolidatedNetAmount: ?int`, `consolidatedStatus: ?string`; `billing: ?BillingDetails`; `paymentMethod: ?PaymentMethodDetails`; `pageSession: array` (default `[]`); `customer: ?Customer`, `customerId: ?string` |
| `Refund` | `amount: ?int`; `currency`, `description`, `remarks`, `paymentId: ?string`; `status: ?RefundStatus`; `reason: ?RefundReason` |
| `Customer` | `name`, `email`, `currency`, `billingStatementPrefix`, `nextBillingStatementSequenceNumber: ?string`; `billing: ?BillingDetails` |
| `CheckoutSession` | `amount: ?int`; `clientSecret`, `currency`, `customerReferenceId`, `description`, `url`, `successUrl`, `cancelUrl`, `statementDescriptor: ?string`; `billingDetailsCollection: ?BillingDetailsCollection`; `captureType: ?CaptureType`; `status: ?CheckoutSessionStatus`; `submitType: ?string`; `lineItems: list<CheckoutSessionLineItem>`; `paymentMethods: list<string>`; `paymentMethodOptions: ?PaymentMethodOptions`; `expiresAt: ?CarbonImmutable`; `paymentIntent: ?PaymentIntent`, `paymentIntentId: ?string`; `customer: ?Customer`, `customerId: ?string` |
| `CheckoutSessionLineItem` (new) | `name`, `description`, `image: ?string`; `amount`, `quantity: ?int` |
| `BillingStatement` | `amount: ?int`; `currency`, `description`, `billingStatementUrl`, `billingStatementMerchantName`, `billingStatementNumber`, `merchantId`, `statementDescriptor`, `setupFutureUsage: ?string`; `billingDetailsCollection: ?BillingDetailsCollection`; `status: ?BillingStatementStatus`; `dueAt`, `finalizedAt: ?CarbonImmutable`; `lineItems: list<BillingStatementLineItem>`; `paymentSettings: ?PaymentSettings`; `paymentIntent: ?PaymentIntent`, `paymentIntentId: ?string`; `customer: ?Customer`, `customerId: ?string` |
| `BillingStatementLineItem` | `description`, `billingStatementId: ?string`; `unitPrice`, `quantity: ?int` |
| `Payout` | `amount`, `netAmount: ?int`; `status: ?PayoutStatus`; `destination: ?PayoutDestination` |
| `PayoutTransaction` | `amount`, `netAmount: ?int`; `transactionId: ?string`; `transactionType: ?PayoutTransactionType` |
| `WebhookEndpoint` | `secretKey(): ?string`; `url`, `description: ?string`; `events: list<string>`; `status: ?WebhookEndpointStatus` |
| `DeletedResource` | `deleted: bool` (default `true`) |
| `SetupIntent` (new) | `clientSecret`, `description`, `paymentMethodId`, `returnUrl: ?string`; `status: ?SetupIntentStatus`; `usage: ?SetupIntentUsage`; `paymentMethods: list<string>`; `nextAction: ?NextAction`; `customer: ?Customer`, `customerId: ?string` |
| `PaymentMethod` (new) | `type: ?PaymentMethodType`; `details: array<string,mixed>` (default `[]`); `billingDetails: ?BillingDetails`; `allowRedisplay: ?string` |
| `CustomerSession` (new) | `clientSecret: ?string`; `customer: ?Customer`, `customerId: ?string`; `components: list<CustomerSessionComponent>`; `expired: ?bool`; `expiredAt: ?CarbonImmutable` |

**Value objects** (extend `DataObject`; all new)

| Class | Properties | Source key(s) |
|---|---|---|
| `Address` | `line1`, `line2`, `city`, `state`, `postalCode`, `country: ?string` | `…address` |
| `BillingDetails` | `name`, `email`, `phone: ?string`; `address: ?Address` | `payment.billing`, `customer.billing`, `payment_method.billing_details` |
| `NextAction` | `type`, `redirectUrl: ?string` | `next_action` |
| `PaymentError` | `code`, `detail: ?string` | `last_payment_error` |
| `CardOptions` | `captureType: ?CaptureType`; `allowedBins`, `allowedFunding: list<string>`; `requestThreeDSecure: ?string` | `payment_method_options.card` |
| `BdoInstallmentOptions` | `installmentTypes: list<string>`; `paymentTerms: list<int>` | `payment_method_options.bdo_installment` |
| `PaymentMethodOptions` | `card: ?CardOptions`; `bdoInstallment: ?BdoInstallmentOptions` | `payment_method_options` |
| `PaymentSettings` | `paymentMethods: list<string>`; `paymentMethodOptions: ?PaymentMethodOptions` | `billing_statement.payment_settings` |
| `PaymentMethodDetails` | `type: ?PaymentMethodType`; `card: ?CardDetails`; `qrph: ?QrPhDetails` (the rest via array access) | `payment.payment_method` |
| `CardDetails` | `first6`, `last4`, `brand`, `approvalCode: ?string` | `payment.payment_method.card`, `payment_method.details` |
| `QrPhDetails` | `accountName`, `last4AccountNumber`, `accountInstitution`, `accountInstitutionName: ?string` | `payment.payment_method.qrph` |
| `PageSessionCustomField` | `name`, `value: ?string` | `payment.page_session.custom_fields[]` |
| `PageSessionLineItem` | `priceId`, `priceDescription`, `productId`, `productName`, `productDescription: ?string`; `priceAmount`, `quantity`, `totalAmount: ?int` | `payment.page_session.line_items[]` |
| `PayoutDestination` | `accountName`, `accountNumber`, `bankName: ?string` | `payout.destination` |
| `CustomerSessionComponent` | `component`, `feature`, `value: ?string` | `customer_session.components[]` |
| `ApiError` | `code: ?ErrorCode`; `detail`, `parameter: ?string` | `errors[]` |

**Enums**

| Enum | Cases (value) | Change |
|---|---|---|
| `PaymentMethodType` | `Card` card, `GCash` gcash, `Maya` maya, `BillEase` billease, `QrPh` qrph, `BdoInstallment` bdo_installment, `ShopeePay` shopeepay (Q13) | renamed from `PaymentMethod` |
| `SetupIntentStatus` | `AwaitingPaymentMethod`, `AwaitingAction` (Q13), `AwaitingNextAction`, `Processing`, `Succeeded`, `Canceled` (snake_case values; `canceled` has one L) | new |
| `SetupIntentUsage` | `OnSession` on_session, `OffSession` off_session | new |
| `PaymentOrigin` | `Api` api, `BillingStatement` billing_statement, `QrphStandee` qrph_standee, `Pages` pages, `Shopify` shopify | new |
| `ErrorCode` | `AccountActivationRequired`, `ActionNotAllowed` (Q17), `AuthInvalid`, `ModeMismatched`, `InternalSystemError`, `ResourceNotFound`, `ResourceInvalidState` (Q15), `RouteNotFound`, `ParameterInvalid`, `ParameterTypeInvalid`, `ParameterRequired`, `ParameterAboveMaximum`, `ParameterBelowMinimum` (snake_case values) | new |
| `WebhookEventType` | add `PaymentRefunded`, `SetupIntentSucceeded`, `PayoutCreated` | 3 cases added |
| all other enums | unchanged | |

## 8. Risks

- **`attach` success path.** Verified end to end through the demo app on 2026-11-14 (Q13): the intent comes back `processing` and `payment_intent.succeeded` follows. ShopeePay attach is still unverified (Q15).
- **Required parameters come from PayRex's reference, not live probes** (Q17). A parameter the reference marks required but PayRex accepts without would make a valid call impossible without `params:`. Mitigation: probe them live before 1.0 is tagged.
- **Undocumented endpoints** (`GET /checkout_sessions`, `GET /customer_sessions/:id`) may change. Their docblocks say so.
- **`PaymentMethod`, `Payout` and three event payloads are docs-derived.** Hydration is tolerant by design (D8), so a wrong guess yields a null property, not an exception.
- **The duplicate guard depends on the cache store.** With the `array` store it only works within one process. A delivery that arrives while the first is still running gets 409 and PayRex retries it (D21).
