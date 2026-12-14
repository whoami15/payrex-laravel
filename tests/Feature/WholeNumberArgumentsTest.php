<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;

/**
 * Call a method as a file without strict_types would, which is how PHP checks a call made through reflection.
 *
 * @param  array<string, mixed>  $arguments
 */
function callWithoutStrictTypes(object $target, string $method, array $arguments): mixed
{
    return (new ReflectionMethod($target, $method))->invokeArgs($target, $arguments);
}

it('refuses a price in pesos instead of sending it as centavos', function (Closure $target, string $method, array $arguments) {
    Payrex::fake();

    expect(fn () => callWithoutStrictTypes($target(), $method, $arguments))
        ->toThrow(InvalidArgumentException::class, 'Send (int) round($pesos * 100) for an amount in pesos');

    Payrex::assertNothingSent();
})->with([
    'checkout line item' => [fn () => Payrex::checkout(), 'item', ['name' => 'Order', 'amount' => '3000.00']],
    'payment intent builder' => [fn () => app(PayrexClient::class), 'paymentIntent', ['amount' => '3000.00']],
    'payment intent create' => [fn () => Payrex::paymentIntents(), 'create', ['amount' => '3000.00']],
    'payment intent update' => [fn () => Payrex::paymentIntents(), 'update', ['id' => 'pi_1', 'amount' => '3000.00']],
    'payment intent capture' => [fn () => Payrex::paymentIntents(), 'capture', ['id' => 'pi_1', 'amount' => '3000.00']],
    'refund create' => [fn () => Payrex::refunds(), 'create', ['paymentId' => 'pay_1', 'amount' => '3000.00', 'reason' => 'others']],
    'billing statement line item create' => [fn () => Payrex::billingStatementLineItems(), 'create', ['billingStatementId' => 'bstm_1', 'description' => 'Hosting', 'unitPrice' => '3000.00', 'quantity' => 1]],
    'billing statement line item update' => [fn () => Payrex::billingStatementLineItems(), 'update', ['id' => 'bstm_li_1', 'unitPrice' => '3000.00']],
    'checkout session line items' => [fn () => Payrex::checkoutSessions(), 'create', ['lineItems' => [['name' => 'Order', 'amount' => 3000.0, 'quantity' => 1]], 'successUrl' => 'https://shop.test/success', 'cancelUrl' => 'https://shop.test/cancel']],
    'params' => [fn () => Payrex::paymentIntents(), 'update', ['id' => 'pi_1', 'params' => ['amount' => 3000.0]]],
    'raw request' => [fn () => app(PayrexClient::class), 'request', ['method' => 'POST', 'uri' => 'payment_intents', 'params' => ['amount' => 3000.0]]],
    'billable model payment intent' => [fn () => new UserWithPayrexCustomer(['payrex_customer_id' => 'cus_1']), 'payrexPaymentIntent', ['amount' => '3000.00']],
    'billable model charge' => [fn () => new UserWithPayrexCustomer(['payrex_customer_id' => 'cus_1']), 'chargeWithPayrex', ['amount' => '3000.00', 'paymentMethodId' => 'pm_1']],
]);

it('refuses a price in pesos given to the facade, which PHP never checks strictly', function () {
    Payrex::fake();

    Payrex::paymentIntent('3000.00');
})->throws(InvalidArgumentException::class, 'Send (int) round($pesos * 100) for an amount in pesos');

it('takes a whole number of centavos given as text', function () {
    Payrex::fake();

    callWithoutStrictTypes(Payrex::paymentIntents(), 'create', ['amount' => '299950']);

    Payrex::assertSent('POST payment_intents', ['amount' => 299950]);
});

it('refuses a quantity with a fraction instead of cutting it', function (Closure $target, string $method, array $arguments) {
    Payrex::fake();

    expect(fn () => callWithoutStrictTypes($target(), $method, $arguments))
        ->toThrow(InvalidArgumentException::class, 'PayRex quantity must be a whole number; 2.5 given.');

    Payrex::assertNothingSent();
})->with([
    'checkout line item' => [fn () => Payrex::checkout(), 'item', ['name' => 'Rice', 'amount' => 5000, 'quantity' => '2.5']],
    'billing statement line item create' => [fn () => Payrex::billingStatementLineItems(), 'create', ['billingStatementId' => 'bstm_1', 'description' => 'Rice', 'unitPrice' => 5000, 'quantity' => '2.5']],
    'billing statement line item update' => [fn () => Payrex::billingStatementLineItems(), 'update', ['id' => 'bstm_li_1', 'quantity' => '2.5']],
    'checkout session line items' => [fn () => Payrex::checkoutSessions(), 'create', ['lineItems' => [['name' => 'Rice', 'amount' => 5000, 'quantity' => 2.5]], 'successUrl' => 'https://shop.test/success', 'cancelUrl' => 'https://shop.test/cancel']],
    'params' => [fn () => Payrex::billingStatementLineItems(), 'update', ['id' => 'bstm_li_1', 'params' => ['quantity' => 2.5]]],
    'raw request' => [fn () => app(PayrexClient::class), 'request', ['method' => 'PUT', 'uri' => 'billing_statement_line_items/bstm_li_1', 'params' => ['quantity' => '2.5']]],
]);

it('takes a whole quantity from a decimal column', function () {
    Payrex::fake();

    callWithoutStrictTypes(Payrex::checkout(), 'item', ['name' => 'Rice', 'amount' => 5000, 'quantity' => '2.00'])
        ->successUrl('https://shop.test/success')
        ->cancelUrl('https://shop.test/cancel')
        ->create();
    callWithoutStrictTypes(Payrex::billingStatementLineItems(), 'create', ['billingStatementId' => 'bstm_1', 'description' => 'Rice', 'unitPrice' => 5000, 'quantity' => '2.00']);

    Payrex::assertSent('POST checkout_sessions', ['line_items.0.quantity' => 2]);
    Payrex::assertSent('POST billing_statement_line_items', ['quantity' => 2]);
});
