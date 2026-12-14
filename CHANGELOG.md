# Changelog

All notable changes to `payrex-laravel` will be documented in this file.

## [Unreleased](https://github.com/whoami15/payrex-laravel/compare/main...HEAD)

### Added

* Every resource of the PayRex API behind the `Payrex` facade: payment intents, payments, refunds, customers, customer sessions, setup intents, checkout sessions, billing statements and their line items, payout transactions, and webhook endpoints. Required arguments come first, optional ones are named arguments, and `params:` takes anything else PayRex accepts
* Fluent builders: `Payrex::checkout()` and `Payrex::paymentIntent()`
* `redirect()` on a checkout session and a billing statement, for a regular request or an Inertia visit
* `list()`, `paginate()` (a Laravel cursor paginator) and `lazy()` (a `LazyCollection` over every page)
* Readonly data objects for every resource, with enums for statuses and types, dates in UTC, and methods such as `isSucceeded()`, `canBeCaptured()` and `refundableAmount()`. A field PayRex leaves out is `null`, and never makes the object fail
* Amounts in centavos, as PayRex takes them. An amount with a decimal point is refused, because a total of `3000.00` pesos would otherwise be charged as ₱30.00
* `Payrex::refunds()->full()`, which refunds what is left of a payment
* `HasPayrexCustomer` for Eloquent models: a PayRex customer for each model, saved payment methods, and `chargeWithPayrex()`, which throws a `ChargeUnconfirmedException` when the customer may have been charged
* A webhook route that verifies the signature, handles each event once, and dispatches a typed Laravel event for every webhook type, plus `WebhookReceived`, `WebhookProcessed` and `WebhookFailed`. It accepts two secrets while you replace one, and can take a secret per request
* `Payrex::constructEvent()` and `Payrex::dispatchWebhook()` for a webhook controller of your own
* `Payrex::withSecretKey()` for an app with several PayRex accounts
* An exception for each kind of failed request, with PayRex's errors and request ID. They all extend `PayrexException`
* Retries of GET requests after a connection failure, a timeout, a rate limit or a server error, with `PAYREX_RETRIES` (off by default). A request that creates or changes something is never sent again, because PayRex has no idempotency keys
* Secret keys and webhook secrets stay out of dumps, logs and stack traces, and an object that holds one, such as a client or a webhook endpoint, cannot be written to a queue or a cache
* `Payrex::fake()`, which answers every request with sample data and records it, assertions such as `Payrex::assertSent()`, and the `InteractsWithPayrex` trait, whose `postPayrexWebhook()` delivers a signed webhook to your app
* Artisan commands: `payrex:install`, and `payrex:webhook-create`, `-list`, `-update`, `-toggle`, `-delete` and `-test`. `php artisan about` shows the version, whether the keys are test or live keys, and the webhook route
* `Payrex::request()` for PayRex endpoints the package has no method for yet
* Guidelines and a `payrex-development` skill for [Laravel Boost](https://laravel.com/docs/boost), installed with `php artisan boost:install`
* Support for Laravel 12.25+ and 13, and PHP 8.3+
