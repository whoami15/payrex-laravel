# Changelog

All notable changes to `payrex-laravel` will be documented in this file.

## [Unreleased](https://github.com/whoami15/payrex-laravel/compare/main...HEAD)

### Added

* `Payrex` facade and `PayrexClient` for the PayRex API. Resource methods take the parameters PayRex requires as arguments, optional ones as named arguments, and anything else through `params:`: `Payrex::paymentIntents()->create(10000)`
* Payment intents: `create()`, `retrieve()`, `retrieveByClientSecret()`, `update()`, `cancel()`, `capture()` and `attach()`. `retrieveByClientSecret()` looks up the intent named in a client secret, such as the one on your return URL, and throws `InvalidClientSecretException` when the value is not a client secret, does not match the intent it names, or names one that does not exist
* Payments: `retrieve()` and `update()`. Refunds: `create()` and `update()`
* Customers: `create()`, `list()`, `paginate()`, `retrieve()`, `update()`, `delete()`, `paymentMethods()` and `deletePaymentMethod()`
* Setup intents (`create()`, `retrieve()`, `retrieveByClientSecret()`, `cancel()`) and customer sessions (`create()`, `retrieve()`) for saving payment methods
* Checkout sessions: `create()`, `list()`, `paginate()`, `retrieve()` and `expire()`, and `$checkoutSession->redirect()`, which sends the customer to the checkout page from a regular request or an Inertia visit
* Billing statements: `create()`, `list()`, `paginate()`, `retrieve()`, `update()`, `delete()`, `finalize()`, `void()`, `markUncollectible()` and `send()`, and their line items: `create()`, `update()` and `delete()`
* Payout transactions: `list()` for a payout
* Webhook endpoints: `create()`, `list()`, `paginate()`, `retrieve()`, `update()`, `delete()`, `enable()` and `disable()`
* `list()` filters as named arguments: `limit`, `before` and `after` on every list, plus `email`, `name` and `metadata` for customers and `url` and `description` for webhooks. `paginate()` takes the same filters and returns a Laravel cursor paginator
* `Payrex::request()` for PayRex endpoints the package has no method for yet, returning a `RawResponse`
* `Payrex::withSecretKey()`, a copy of the client that sends its requests with another secret key, such as a tenant's
* A default currency, applied to every request that takes one
* Immutable data objects for every resource, with enums for status and type values, typed value objects for nested structures, `CarbonImmutable` timestamps in UTC, and each related object as an object property and an ID property (`customer` and `customerId`). Array access with PayRex's keys works too
* Exceptions by HTTP status (`AuthenticationException`, `InvalidRequestException`, `ResourceNotFoundException`, `RateLimitException`) carrying the request ID and PayRex's errors as `ApiError` objects, with `firstError()`, `hasErrorCode()` and `errorsByParameter()`. `ApiConnectionException` for connection failures and `UnexpectedResponseException` for a successful answer that is not a resource. All of them extend `PayrexException`
* `MissingSecretKeyException`, thrown by the first API request when no secret key is configured, so webhook verification works without one
* Automatic retries for GET requests, including connection failures, and configurable timeouts
* Resource IDs are URL-encoded in request paths, and a URI that is not a path is refused, so neither an ID nor a path can send the secret key to another endpoint or host
* A webhook route, registered once `PAYREX_WEBHOOK_SECRET` is set, that verifies the signature and dispatches a Laravel event for each webhook type, with `data()` typed to its resource, plus `WebhookReceived` for every delivery. A redelivered event is acknowledged without dispatching its events again (`PAYREX_WEBHOOK_DEDUPLICATE`)
* `payrex.webhook.middleware` config for extra middleware on the webhook route, and `VerifyWebhookSignature::resolveSecretUsing()` for a webhook secret per request, such as one per tenant
* `Payrex::constructEvent()` and `PayrexEvent::dispatchWebhook()` for verifying and dispatching webhooks in a controller of your own
* `HasPayrexCustomer` trait for Eloquent models: create or find the PayRex customer, find the model for a customer ID, save payment methods with setup intents and customer sessions, list and delete them, and charge a saved method with `chargeWithPayrex()`
* `Payrex::fake()` for testing without HTTP, with `assertSent()`, `assertSentExactly()`, `assertNotSent()`, `assertNothingSent()` and `assertSentCount()`, and default responses based on real PayRex payloads. A failed assertion lists the requests that were sent
* `Testing\InteractsWithPayrex` for your test case, with `postPayrexWebhook()` to deliver a signed webhook to your app, and `Testing\WebhookPayload` for building signed webhook payloads
* `payrex:webhook-list`, `payrex:webhook-create`, `payrex:webhook-update`, `payrex:webhook-delete`, `payrex:webhook-toggle` and `payrex:webhook-test` commands
* Laravel 12 and 13 on PHP 8.3+
