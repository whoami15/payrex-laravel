# Development

## Adding a New API Resource (Checklist)

When PayRex adds a new API endpoint, follow these steps in order:

1. **Fixture** — Capture a real response from the PayRex test API, sanitize IDs and secrets to `xxxxx` placeholders, and save it as `tests/fixtures/new_resource/<action>.json`. Never invent a response shape.
2. **Data object** — Create `src/Data/NewResource.php` as a `final readonly class` extending `PayrexObject` (or `DataObject` for a value object without an `id`). Promoted, named-argument constructor whose first parameter is `array $attributes`, plus a `from()` factory that reads every field through a `cast*` helper.
3. **Enum** (if needed) — Create `src/Enums/NewResourceStatus.php` as a string-backed enum whose values match the API's strings.
4. **Resource class** — Create `src/Resources/NewResourceResource.php` as a `final class` extending `ApiResource`. Every method that sends parameters takes the ones PayRex requires first, as non-null arguments, then one nullable named argument per optional PayRex parameter, then `array $params = []` last, all merged with `mergeNamed()`. `currency` stays optional because `withDefaultCurrency()` sends `PHP` (D58). An amount is typed `int|float` and its parameter goes in `FormEncoder::AMOUNTS`, which refuses a float (D30). A `quantity` is typed the same way, but only a fraction is refused. A parameter that is a group of fields, such as `address`, goes in `FormEncoder::FIELD_GROUPS`, so that an empty one is left out instead of refused (D31). A listable endpoint gets `list(?int $limit, ?string $before, ?string $after, …filters, array $params = [])` through `requestList()`, `paginate(int $perPage = 10, …filters, array $params = [], array $options = [])` through `requestPage()`, and `lazy(int $chunkSize = 100, …filters, array $params = [])` through `requestLazy()`. Add the class to the signature-order dataset and a row per method to the request dataset in `tests/Feature/Resources/NamedArgumentsTest.php`.
5. **Register the resource** — `PayrexClient`: a public accessor that creates the resource: `return new RefundResource($this->transport);`. `Facades/Payrex.php`: a `@method static` line. Registration tests: the accessor list in `tests/Unit/PayrexClientTest.php`, the facade list in `tests/Feature/FacadeTest.php`, and the dataset in `tests/Feature/Resources/ApiResourceTest.php`.
6. **Resource map** — Add the resource type to `PayrexObject::RESOURCE_MAP` and to the dataset of `resolves each resource type to the correct DTO class` in `tests/Unit/Data/PayrexObjectTest.php`.
7. **Fake** — Add a stub in `stubs/` (copied from the fixture), a row to `FakeResponder::ENDPOINTS` with the stub's name and its endpoints (`'POST refunds'`, `'PUT refunds/*'`), a row per endpoint in the endpoint dataset of `tests/Feature/Testing/PayrexFakeTest.php`, and a row in the `StubTest` dataset.
8. **Tests** — Feature test for the resource class (`tests/Feature/Resources/`), unit test for the data object (`tests/Unit/Data/`).
9. **Documents** — Add the change under `[Unreleased]` in `CHANGELOG.md`, and to the README and the reference file of its topic in `resources/boost/skills/payrex-development/` when it is something an app calls. `DocumentedExamplesTest` checks their PHP examples. The guideline in `resources/boost/guidelines/` stays at about 1 KB (D51).
10. **Run checks** — `composer analyse && composer test && composer format`

### Base Class Patterns

**`ApiResource` — How resource classes work:**

Every resource class extends `ApiResource`, which holds the internal `Transport`. Resource methods send through `requestResource()`, which calls the transport and hydrates the typed data object (a successful body without an `id` becomes `UnexpectedResponseException`). Paths with an ID are built with `path()`, which refuses a segment with anything but letters, digits, `_` and `-`; never interpolate an ID into a path. Named arguments are merged over the parameter array with an explicit key list:

```php
public function create(
    int|float $amount,
    ?string $description = null,
    Customer|string|null $customerId = null,
    array $params = [],
): PaymentIntent {
    return $this->requestResource(PaymentIntent::class, 'POST', $this->resourceUri(), $this->withDefaultCurrency($this->mergeNamed($params, [
        'amount' => $amount,
        'description' => $description,
        'customer_id' => $this->resolveNullableId($customerId),
    ])));
}

public function retrieve(PaymentIntent|string $id): PaymentIntent
{
    return $this->requestResource(PaymentIntent::class, 'GET', $this->path($id));
}

public function cancel(PaymentIntent|string $id): PaymentIntent
{
    return $this->requestResource(PaymentIntent::class, 'POST', $this->path($id, 'cancel'));
}
```

**`DataObject` and `PayrexObject` — How data objects work:**

`DataObject` holds the raw attributes, array access, JSON serialization and the tolerant `cast*` helpers. `PayrexObject` extends it for resources with an `id` and provides `id`, `resource`, `livemode`, `metadata`, `createdAt` and `updatedAt`. The `from()` factory maps snake_case API keys to camelCase properties through the helpers, which return `null` (or `[]`) instead of throwing on missing or mistyped values. A related object is an object property plus an `…Id` property:

```php
final readonly class PaymentIntent extends PayrexObject
{
    public function __construct(
        array $attributes,
        public ?int $amount = null,
        public ?PaymentIntentStatus $status = null,
        public ?Customer $customer = null,
        public ?string $customerId = null,
        // ...
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            amount: self::castInt($attributes, 'amount'),
            status: self::castEnum($attributes, 'status', PaymentIntentStatus::class),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
            // ...
        );
    }
}
```

### `@internal` Annotation

Use `@internal` on classes or methods that are `public` for technical reasons (e.g., cross-class access within the package) but should not be called by consumers. Currently used on `Transport`, `HttpTransport` (the HTTP layer that resources depend on), `RequestGuard`, `FormEncoder`, `Support\Amount`, `Support\Integer`, `Support\NestedArray`, `Support\Timestamp`, `Testing\FakeResponder`, `Testing\Stub`, `WebhookSignature`, the traits in `Commands\Concerns` and `Exceptions\Concerns`, `PayrexClient::withTransport()`, `PayrexObject::constructFrom()`, `classFor()` and `hasId()`, `PayrexEvent::constructFrom()`, `dispatchWebhook()` and `isValidWebhookPayload()`, `PayrexCollection::toCursorPaginator()`, and the static factories of the exceptions (D62). When adding new classes or methods that fit this pattern, always annotate them:

```php
/**
 * @internal
 */
final class HttpTransport implements Transport
```

## Adding a New Webhook Event (Checklist)

1. **Add enum case** — Add the event type to `WebhookEventType`, using the name the API accepts when a webhook is created.
2. **Create event class** — Create `src/Events/NewResourceEventName.php` as a `final class` extending `PayrexEvent`, with a class docblock describing when it is dispatched and an `@extends PayrexEvent<DataClass>` line.
3. **Map enum to class** — Add the arm in `WebhookEventType::eventClass()`.
4. **Webhook payload** — If the event implies a status or other field change, add an adjustments row in `WebhookPayload::adjustments()`.
5. **Fixture** — Create the webhook payload fixture in `tests/fixtures/webhooks/`.
6. **Tests** — Add the type to the expected map in `tests/Unit/Events/EventDataTypesTest.php`, a row to the `dispatches correct event class for each event type` dataset in `tests/Feature/Http/Controllers/WebhookControllerTest.php`, and a row to the dataset in `tests/Unit/Events/WebhookPayloadsTest.php`, which reads the fixture of step 5.

## Commit Messages

Follow the [Conventional Commits](https://www.conventionalcommits.org/) specification:

```
<type>(<scope>): <short summary>

<optional body>
```

**Types:** `feat` (new feature), `fix` (bug fix), `refactor` (neither fix nor feature), `test` (tests), `docs` (documentation), `chore` (maintenance), `style` (formatting).

**Scope** is the area of the package affected (e.g., `payment-intents`, `webhooks`, `client`, `config`).

**Examples:**

```
feat(refunds): add RefundResource with create and update
fix(webhooks): use hash_equals for constant-time signature comparison
test(customers): add error path tests for CustomerResource
test(webhooks): add billing_statement.overdue tests
refactor(transport): extract retry logic into its own method
docs(readme): add webhook setup instructions
chore(ci): add PHP 8.4 to test matrix
```

**Rules:**

- Subject line max 72 characters, lowercase, no period at the end
- Use imperative mood ("add", "fix", "update" — not "added", "fixes", "updated")
- Body is optional but encouraged for non-trivial changes — explain *why*, not just *what*
- Breaking changes: add `BREAKING CHANGE:` in body or `!` after type (e.g., `feat(client)!: rename constructEvent to parseWebhook`)

## Versioning & Breaking Changes

This package follows semver.

**Breaking changes (requires major version bump after 1.0):** removing/renaming public methods or DTO properties, changing return types or constructor signatures of non-internal classes, removing enum cases or config keys, changing event class names/namespaces.

**Not breaking:** adding new public methods, classes, enum cases, events, exceptions, or optional config keys with defaults. Changing `protected` or `@internal` method signatures. Improving exception messages.

### Version Bump Guide

| Change | Example | Bump |
|---|---|---|
| New resource, method, or event class | `PayoutResource` with `list()` | **minor** (1.x.0) |
| New DTO properties that expose previously inaccessible data | New `disputeId` field from a new API feature | **minor** (1.x.0) |
| New typed properties for data already accessible via array access | Adding `$session->customerId` when `$session['customer_id']` already worked | **patch** (1.0.x) |
| PHPDoc-only changes (adding `@param` fields) | Adding `customer_id` to a resource's `create()` PHPDoc | **patch** (1.0.x) |
| Bug fix | Wrong enum mapping, incorrect URL path | **patch** (1.0.x) |
| Removing/renaming public methods, properties, enum cases | Renaming `cancel()` to `void()` | **major** (x.0.0) |

**Rule of thumb:** If consumers need to change their code, it's major. If they get new capabilities, it's minor. If existing behavior is improved or corrected, it's patch.

## Changelog

Add changes to the `[Unreleased]` section of `CHANGELOG.md` using [Keep a Changelog](https://keepachangelog.com/) format. A GitHub Action moves entries from `[Unreleased]` to the release version automatically on publish.

```markdown
## [Unreleased]

### Added
- `customerId` and `customer` properties on `CheckoutSession` DTO

### Fixed
- Webhook signature verification now uses constant-time comparison
```

Group under `Added`, `Changed`, `Deprecated`, `Removed`, `Fixed`, `Security`. Only include categories with entries. Only list user-facing changes — PHPDoc fixes, internal refactors, and test updates don't need changelog entries.
