<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Testing\Stub;

it('ships a stub that hydrates to the right data object', function (string $name, string $class) {
    $object = PayrexObject::constructFrom(Stub::load($name));

    expect($object)->toBeInstanceOf($class)
        ->and($object->id)->toEndWith('_xxxxx')
        ->and($object->resource)->toBe($name);
})->with([
    ['payment_intent', PaymentIntent::class],
    ['payment', Payment::class],
    ['refund', Refund::class],
    ['customer', Customer::class],
    ['customer_session', CustomerSession::class],
    ['setup_intent', SetupIntent::class],
    ['payment_method', PaymentMethod::class],
    ['checkout_session', CheckoutSession::class],
    ['billing_statement', BillingStatement::class],
    ['billing_statement_line_item', BillingStatementLineItem::class],
    ['payout', Payout::class],
    ['payout_transaction', PayoutTransaction::class],
    ['webhook', WebhookEndpoint::class],
]);

it('ships no real identifiers or secrets', function () {
    $offenders = [];

    foreach (glob(__DIR__.'/../../../stubs/*.json') as $path) {
        $contents = (string) file_get_contents($path);

        if (preg_match('/(sk|pk)_(test|live)_|whsk_(?!xxxxx)|merc_|_(?!xxxxx|secret)[A-Za-z0-9]{24,}/', $contents) === 1) {
            $offenders[] = basename($path);
        }
    }

    expect($offenders)->toBe([]);
});

it('reports whether a stub exists and rejects unknown names', function () {
    expect(Stub::exists('payment_intent'))->toBeTrue()
        ->and(Stub::exists('cash_balance'))->toBeFalse()
        ->and(fn () => Stub::load('cash_balance'))->toThrow(InvalidArgumentException::class, 'Unknown PayRex stub [cash_balance].');
});
