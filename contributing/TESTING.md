# Testing

## Framework & Setup

- **Framework:** Pest 4 with Laravel and Arch plugins
- **Package testing:** Orchestra Testbench (uses `WithWorkbench`)
- **HTTP mocking:** `Http::fake()` with JSON fixtures in `tests/fixtures/` for resource and transport tests; `Payrex::fake()` (the package's own transport fake) for code built on top of resources
- **Helper:** `loadFixture(string $path): array` defined in `tests/Pest.php`
- **Base class:** `tests/TestCase.php` — sets `sk_test_12345`, `pk_test_12345`, `whsk_test_secret`, uses `Testing\InteractsWithPayrex` (so `$this->postPayrexWebhook()` is available, and PHPStan analyses the trait through it), fails a request that no `Http::fake()` answers (`Http::preventStrayRequests()`), and turns a deprecation raised in `src/` into an `ErrorException` (`failOnPackageDeprecations()`). Laravel's error handler drops deprecations while tests run, so `failOnDeprecation` in `phpunit.xml.dist` only covers the Arch tests, which run without Laravel; vendor deprecations are still dropped

## Directory Structure

```
tests/
├── Arch/                          # Structural rules (strict_types, final, no dd/dump/ray)
├── Feature/
│   ├── Builders/                  # CheckoutBuilder and PaymentIntentBuilder through Payrex::fake()
│   ├── Commands/                  # Artisan command tests (payrex:webhook-create, -list and -test)
│   ├── Concerns/                  # Trait tests (HasPayrexCustomer)
│   ├── Exceptions/                # Exceptions through Laravel's handler (the log entry of a reported PayrexApiException)
│   ├── Events/                    # Event dispatch tests (uses Event::fake())
│   │   └── DispatchWebhookTest.php
│   ├── Http/Controllers/          # Controller tests (WebhookController, duplicate guard)
│   ├── Http/PayrexRedirectTest.php # Checkout redirect for regular requests and Inertia visits
│   ├── Middleware/                 # Middleware tests (VerifyWebhookSignature)
│   ├── Resources/                 # Integration tests — Http::fake() → Client → Resource → data object
│   │   ├── ApiResourceTest.php    # Cross-resource rules (no idempotency keys, unsafe IDs), list(), paginate() and lazy()
│   │   └── NamedArgumentsTest.php # Signature order (required, named, params last) and the PayRex parameters each argument sends, lazy() included
│   ├── Testing/
│   │   ├── InteractsWithPayrexTest.php # postPayrexWebhook(): signing, test secret, custom route; the resolver reset on teardown
│   │   └── PayrexFakeTest.php     # Payrex::fake(): default payloads, overrides, sequence(), assertions, withSecretKey(), endpoint dataset
│   ├── Transport/
│   │   └── HttpTransportTest.php  # HTTP behavior — verbs, auth, GET-only retry, error mapping, encoding, path guard
│   ├── WholeNumberArgumentsTest.php # Every way to give an amount or a quantity refuses pesos or a fraction, also from a file without strict_types
│   ├── CurrencyDefaultTest.php    # PHP is sent when the caller names no currency, through Http::fake()
│   ├── FacadeTest.php             # Facade resolves to PayrexClient
│   ├── PayrexClientTest.php       # Client behavior — webhooks, raw requests
│   ├── ServiceProviderTest.php    # Config publishing, scoped bindings, the php artisan about section
│   ├── WebhookRouteConfigTest.php # The webhook route and its settings, also with a route cache
│   └── WebhookSignatureTest.php   # HMAC-SHA256 signature verification
├── Unit/
│   ├── Data/                      # Data objects, DataObject cast helpers, value objects, conventions
│   ├── Enums/                     # Enum cases and values
│   ├── Events/                    # Event construction and data hydration
│   │   ├── EventDataTypesTest.php # Every event declares @extends PayrexEvent<…> with the right type
│   │   ├── PayrexEventTest.php    # Shared base behavior: the event class for a type, isLiveMode(), envelope accessors
│   │   └── WebhookPayloadsTest.php # The recorded webhook of each event type: event class, data(), status, previousAttributes()
│   ├── Testing/                   # RecordedRequest, Stub, WebhookPayload (make(), event(), signature())
│   ├── Support/                   # Amount
│   ├── Transport/                 # FormEncoder, RequestGuard
│   ├── BoostFilesTest.php         # The README and the Laravel Boost files name only classes that exist; the guideline renders through Blade; SKILL.md lists every reference file
│   ├── DocumentedExamplesTest.php # PHPStan over every PHP example of the README and the Boost files, in one run
│   ├── ExceptionsTest.php         # Exception factories, ApiError, error codes, messages
│   ├── PayrexClientTest.php       # Client construction and resource accessor tests (no HTTP)
│   └── SecretsTest.php            # Exports every object that holds a secret in every way PHP and Laravel have, and looks for the secret
├── Examples/                      # What DocumentedExamplesTest needs: the app models of the examples (App.php) and its PHPStan config
├── Models/                        # Eloquent models using HasPayrexCustomer (also how PHPStan analyses the trait)
├── Types/                         # Consumer code PHPStan must accept; never run (see below)
└── fixtures/                      # JSON API response fixtures
```

## What Goes Where

- **Feature tests** (`tests/Feature/`) — Anything that uses `Http::fake()`, the Laravel container, or boots the framework. All resource tests live here because they test the full chain: `PayrexClient` → resource → `HttpTransport` → HTTP → data object hydration → `Http::assertSent()`. Transport tests (`Transport/HttpTransportTest.php`) test HTTP concerns directly. Also includes service provider, facade, middleware, controllers, commands, and webhook tests.
- **Unit tests** (`tests/Unit/`) — Pure PHP tests with no framework dependencies. DTO construction via `new` or `::from()`, enum casting, exception factory methods, `PayrexObject` array access, event class construction.
- **Arch tests** (`tests/Arch/`) — Structural rules via Pest's arch plugin: strict types, final classes, naming conventions, no debug functions.
- **Type tests** (`tests/Types/`) — Classes of consumer code that `composer analyse` checks and nothing runs: arguments built the way an app builds them (a filtered collection's `all()`, metadata with numbers) and return types a test or listener relies on (`WebhookPayload::event()`, `lazy()`). A change to a public docblock type gets a method here. A line that must stay rejected carries `// @phpstan-ignore <identifier> (reason)`; when the type gets looser the ignore matches nothing and PHPStan fails with `ignore.unmatchedIdentifier`. To check a type test, loosen the docblock and run `composer analyse`: it must fail.

- **Documented examples** — `DocumentedExamplesTest` writes the PHP blocks of the README and every Boost file to `build/examples`, each on the lines it has in the document, and runs PHPStan over them. A new file in `resources/boost/` is included by itself. A failure names the document and the line. An example that uses a variable without defining it needs that variable in `EXAMPLE_VARIABLES`; an example that uses a new app model or property needs it in `tests/Examples/App.php`.

**The rule:** If the test calls `Http::fake()` or depends on the Laravel service container, it's a Feature test. If it's `new ClassName()` with pure assertions, it's a Unit test. Feature tests that mirror a `src/` subdirectory go in the matching subdir; otherwise they stay at the `Feature/` root.

## Testing Patterns

- **One test file per source class** — mirror the `src/` directory structure
- **Always use full URLs in `Http::fake()`** — e.g., `'https://api.payrexhq.com/payment_intents'`, not wildcard patterns. The one exception: a GET request with a query string takes a single trailing `*` (`'https://api.payrexhq.com/customers*'`)
- **Instantiate directly in tests** — use `PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com')` for client/resource tests, or `new HttpTransport('sk_test_123', 'https://api.payrexhq.com', 30, 30, 0, 100)` for transport tests. Don't use the Facade in resource tests
- **`Http::fake()` or `Payrex::fake()`** — resource tests use `Http::fake()` because they test the wire format. Tests of code built on top of resources (the billable trait, commands, consumer-style flows) use `Payrex::fake()` and assert with `Payrex::assertSent('POST refunds', [...])` or a closure over `RecordedRequest`. Webhook flows post with `$this->postPayrexWebhook()`
- **Real data only** — new fixtures and stubs come from real PayRex API responses, sanitized to `xxxxx` placeholders. Never invent a response shape
- **Always assert on the HTTP request** — use `Http::assertSent()` to verify method, URL, and body parameters
- **Chain `expect()` with `->and()`** for multiple assertions on the same subject
- **Test success paths in resource tests** — error handling is centralized in `HttpTransport`, so error paths (400, 401, 404, 429, 500, connection failures) are tested once in `Transport/HttpTransportTest.php`, not duplicated in each resource test. Command error handling (friendly messages via `$this->components->error()`) is tested in each command's test file
- **Webhook tests** — verify signature validation, event dispatch, and rejection of invalid payloads
- **Time comes from Carbon** — `WebhookSignature` and `WebhookPayload` read `CarbonImmutable::now()`, so `Carbon::setTestNow()` and `$this->travel()` move signing and verification together; sign with `buildWebhookSignature()` (which does the same), never with a raw `time()`
- **Mutation testing** — `XDEBUG_MODE=off php -d pcov.enabled=1 vendor/bin/pest --mutate --everything --parallel --covered-only` finds code no test exercises. Its survivors in `Testing/InteractsWithPayrex.php` are not real: the package `TestCase` loads the trait before Pest applies the mutation, so the tests run the original code (a survivor applied by hand fails two tests). Check a survivor elsewhere by applying it by hand before writing a test for it. Do not add `--processes`: every mutated run then refuses the option and fails, which Pest counts as a caught mutation, so the score is far too high
- **Never put assertions inside try/catch blocks**, and do not catch into a variable to assert on it afterwards — use `->throws()`, or `expect(fn () => …)->toThrow(function (InvalidRequestException $exception) { … })` to inspect the exception, so a missing exception fails the test instead of skipping the assertions

## Example Test

```php
it('creates a payment intent', function () {
    Http::fake(['https://api.payrexhq.com/payment_intents' => Http::response(loadFixture('payment_intent/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->paymentIntents()->create(
        amount: 10000,
        currency: 'PHP',
        paymentMethods: ['card', 'gcash'],
    );

    expect($result)->toBeInstanceOf(PaymentIntent::class)
        ->and($result->id)->toBe('pi_xxxxx')
        ->and($result->amount)->toBe(10000)
        ->and($result->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod);

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.payrexhq.com/payment_intents'
            && $request->method() === 'POST'
            && $request['amount'] === '10000'
            && $request['currency'] === 'PHP';
    });
});
```
