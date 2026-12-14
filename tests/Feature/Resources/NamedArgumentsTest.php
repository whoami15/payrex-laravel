<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Resources\BillingStatementLineItemResource;
use LegionHQ\LaravelPayrex\Resources\BillingStatementResource;
use LegionHQ\LaravelPayrex\Resources\CheckoutSessionResource;
use LegionHQ\LaravelPayrex\Resources\CustomerResource;
use LegionHQ\LaravelPayrex\Resources\CustomerSessionResource;
use LegionHQ\LaravelPayrex\Resources\PaymentIntentResource;
use LegionHQ\LaravelPayrex\Resources\PaymentResource;
use LegionHQ\LaravelPayrex\Resources\PayoutTransactionResource;
use LegionHQ\LaravelPayrex\Resources\RefundResource;
use LegionHQ\LaravelPayrex\Resources\SetupIntentResource;
use LegionHQ\LaravelPayrex\Resources\WebhookResource;

it('sends named arguments as PayRex parameters', function (string $resource, string $method, array $arguments, string $verb, string $path, array $expected) {
    $fake = Payrex::fake();

    Payrex::{$resource}()->{$method}(...$arguments);

    $request = $fake->recorded()[0];

    expect($request->is($verb, $path))->toBeTrue()
        ->and($request->params)->toEqual($expected);
})->with([
    'payment intent create' => ['paymentIntents', 'create', [
        'amount' => 10000,
        'paymentMethods' => [PaymentMethodType::Card, 'gcash'],
        'description' => 'Order 1',
        'statementDescriptor' => 'SHOP',
        'customerId' => 'cus_1',
        'paymentMethodOptions' => ['card' => ['capture_type' => CaptureType::Manual]],
        'metadata' => ['order_id' => '1'],
    ], 'POST', 'payment_intents', [
        'amount' => 10000,
        'payment_methods' => ['card', 'gcash'],
        'description' => 'Order 1',
        'statement_descriptor' => 'SHOP',
        'customer_id' => 'cus_1',
        'payment_method_options' => ['card' => ['capture_type' => 'manual']],
        'metadata' => ['order_id' => '1'],
        'currency' => 'PHP',
    ]],
    'payment intent update' => ['paymentIntents', 'update', ['id' => 'pi_1', 'amount' => 15000, 'description' => 'Changed', 'customerId' => 'cus_2'], 'PUT', 'payment_intents/pi_1', [
        'amount' => 15000,
        'description' => 'Changed',
        'customer_id' => 'cus_2',
    ]],
    'payment intent capture' => ['paymentIntents', 'capture', ['id' => 'pi_1', 'amount' => 5000], 'POST', 'payment_intents/pi_1/capture', ['amount' => 5000]],
    'payment intent attach' => ['paymentIntents', 'attach', ['id' => 'pi_1', 'paymentMethodId' => 'pm_1'], 'POST', 'payment_intents/pi_1/attach', ['payment_method_id' => 'pm_1']],
    'payment update' => ['payments', 'update', ['id' => 'pay_1', 'description' => 'Note', 'metadata' => ['k' => 'v']], 'PUT', 'payments/pay_1', [
        'description' => 'Note',
        'metadata' => ['k' => 'v'],
    ]],
    'refund create' => ['refunds', 'create', [
        'paymentId' => 'pay_1',
        'amount' => 5000,
        'reason' => RefundReason::RequestedByCustomer,
        'description' => 'Returned',
        'remarks' => 'Box unopened',
        'metadata' => ['k' => 'v'],
    ], 'POST', 'refunds', [
        'payment_id' => 'pay_1',
        'amount' => 5000,
        'reason' => 'requested_by_customer',
        'description' => 'Returned',
        'remarks' => 'Box unopened',
        'metadata' => ['k' => 'v'],
        'currency' => 'PHP',
    ]],
    'refund update' => ['refunds', 'update', ['id' => 're_1', 'metadata' => ['k' => 'v']], 'PUT', 'refunds/re_1', ['metadata' => ['k' => 'v']]],
    'setup intent create' => ['setupIntents', 'create', [
        'customerId' => 'cus_1',
        'paymentMethods' => [PaymentMethodType::GCash],
        'usage' => SetupIntentUsage::OffSession,
        'description' => 'Save for later',
        'metadata' => ['k' => 'v'],
    ], 'POST', 'setup_intents', [
        'customer_id' => 'cus_1',
        'payment_methods' => ['gcash'],
        'usage' => 'off_session',
        'description' => 'Save for later',
        'metadata' => ['k' => 'v'],
    ]],
    'customer session create' => ['customerSessions', 'create', [
        'customerId' => 'cus_1',
        'paymentIntentId' => 'pi_1',
        'components' => ['payment_element' => ['payment_method_save' => 'enabled']],
    ], 'POST', 'customer_sessions', [
        'customer_id' => 'cus_1',
        'payment_intent_id' => 'pi_1',
        'components' => ['payment_element' => ['payment_method_save' => 'enabled']],
    ]],
    'customer create' => ['customers', 'create', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'billingDetails' => ['phone' => '09170000000'],
        'billingStatementPrefix' => 'JUAN',
        'nextBillingStatementSequenceNumber' => 5,
        'metadata' => ['k' => 'v'],
    ], 'POST', 'customers', [
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'billing_details' => ['phone' => '09170000000'],
        'billing_statement_prefix' => 'JUAN',
        'next_billing_statement_sequence_number' => 5,
        'metadata' => ['k' => 'v'],
        'currency' => 'PHP',
    ]],
    'customer update' => ['customers', 'update', ['id' => 'cus_1', 'name' => 'New Name', 'email' => 'new@example.com'], 'PUT', 'customers/cus_1', [
        'name' => 'New Name',
        'email' => 'new@example.com',
    ]],
    'checkout session create' => ['checkoutSessions', 'create', [
        'lineItems' => [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        'successUrl' => 'https://shop.test/ok',
        'cancelUrl' => 'https://shop.test/cancel',
        'paymentMethods' => ['card'],
        'customerId' => 'cus_1',
        'customerReferenceId' => 'order-1',
        'description' => 'Order 1',
        'expiresAt' => new DateTimeImmutable('@1800000000'),
        'billingDetailsCollection' => 'always',
        'submitType' => 'Donate now',
        'paymentMethodOptions' => ['card' => ['capture_type' => 'manual']],
        'metadata' => ['k' => 'v'],
    ], 'POST', 'checkout_sessions', [
        'line_items' => [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        'success_url' => 'https://shop.test/ok',
        'cancel_url' => 'https://shop.test/cancel',
        'payment_methods' => ['card'],
        'customer_id' => 'cus_1',
        'customer_reference_id' => 'order-1',
        'description' => 'Order 1',
        'expires_at' => 1800000000,
        'billing_details_collection' => 'always',
        'submit_type' => 'Donate now',
        'payment_method_options' => ['card' => ['capture_type' => 'manual']],
        'metadata' => ['k' => 'v'],
        'currency' => 'PHP',
    ]],
    'checkout session create with statement descriptor' => ['checkoutSessions', 'create', [
        'lineItems' => [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        'successUrl' => 'https://shop.test/ok',
        'cancelUrl' => 'https://shop.test/cancel',
        'statementDescriptor' => 'MYSTORE',
    ], 'POST', 'checkout_sessions', [
        'line_items' => [['name' => 'Mug', 'amount' => 30000, 'quantity' => 1]],
        'success_url' => 'https://shop.test/ok',
        'cancel_url' => 'https://shop.test/cancel',
        'statement_descriptor' => 'MYSTORE',
        'currency' => 'PHP',
    ]],
    'checkout session list' => ['checkoutSessions', 'list', ['limit' => 5, 'after' => 'cs_1'], 'GET', 'checkout_sessions', ['limit' => 5, 'after' => 'cs_1']],
    'billing statement create' => ['billingStatements', 'create', [
        'customerId' => 'cus_1',
        'description' => 'November',
        'billingDetailsCollection' => BillingDetailsCollection::Auto,
        'paymentSettings' => ['payment_methods' => ['card']],
        'metadata' => ['k' => 'v'],
    ], 'POST', 'billing_statements', [
        'customer_id' => 'cus_1',
        'description' => 'November',
        'billing_details_collection' => 'auto',
        'payment_settings' => ['payment_methods' => ['card']],
        'metadata' => ['k' => 'v'],
        'currency' => 'PHP',
    ]],
    'billing statement create with future usage' => ['billingStatements', 'create', [
        'params' => ['setup_future_usage' => 'on_session'],
        'customerId' => 'cus_1',
    ], 'POST', 'billing_statements', [
        'customer_id' => 'cus_1',
        'setup_future_usage' => 'on_session',
        'currency' => 'PHP',
    ]],
    'billing statement update' => ['billingStatements', 'update', [
        'id' => 'bstm_1',
        'customerId' => 'cus_2',
        'description' => 'December',
        'dueAt' => new DateTimeImmutable('@1800000000'),
        'paymentSettings' => ['payment_methods' => ['gcash']],
    ], 'PUT', 'billing_statements/bstm_1', [
        'customer_id' => 'cus_2',
        'description' => 'December',
        'due_at' => 1800000000,
        'payment_settings' => ['payment_methods' => ['gcash']],
    ]],
    'line item create' => ['billingStatementLineItems', 'create', ['billingStatementId' => 'bstm_1', 'description' => 'Pro plan', 'unitPrice' => 99900, 'quantity' => 1], 'POST', 'billing_statement_line_items', [
        'billing_statement_id' => 'bstm_1',
        'description' => 'Pro plan',
        'unit_price' => 99900,
        'quantity' => 1,
    ]],
    'line item update' => ['billingStatementLineItems', 'update', ['id' => 'bstm_li_1', 'description' => 'Team plan', 'unitPrice' => 199900, 'quantity' => 2], 'PUT', 'billing_statement_line_items/bstm_li_1', [
        'description' => 'Team plan',
        'unit_price' => 199900,
        'quantity' => 2,
    ]],
    'webhook create' => ['webhooks', 'create', [
        'url' => 'https://shop.test/payrex/webhook',
        'events' => [WebhookEventType::PaymentIntentSucceeded, 'refund.created'],
        'description' => 'Orders',
    ], 'POST', 'webhooks', [
        'url' => 'https://shop.test/payrex/webhook',
        'events' => ['payment_intent.succeeded', 'refund.created'],
        'description' => 'Orders',
    ]],
    'webhook update' => ['webhooks', 'update', ['id' => 'wh_1', 'events' => ['payout.deposited']], 'PUT', 'webhooks/wh_1', ['events' => ['payout.deposited']]],
    'webhook list' => ['webhooks', 'list', ['limit' => 100, 'url' => 'https://shop.test/payrex/webhook', 'description' => 'Orders'], 'GET', 'webhooks', [
        'limit' => 100,
        'url' => 'https://shop.test/payrex/webhook',
        'description' => 'Orders',
    ]],
    'customer list' => ['customers', 'list', ['limit' => 5, 'before' => 'cus_9', 'email' => 'juan@example.com', 'name' => 'Juan', 'metadata' => ['tier' => 'gold']], 'GET', 'customers', [
        'limit' => 5,
        'before' => 'cus_9',
        'email' => 'juan@example.com',
        'name' => 'Juan',
        'metadata' => ['tier' => 'gold'],
    ]],
    'customer payment methods' => ['customers', 'paymentMethods', ['customerId' => 'cus_1', 'limit' => 3, 'after' => 'pm_1'], 'GET', 'customers/cus_1/payment_methods', ['limit' => 3, 'after' => 'pm_1']],
    'billing statement list' => ['billingStatements', 'list', ['limit' => 20], 'GET', 'billing_statements', ['limit' => 20]],
    'payout transactions list' => ['payoutTransactions', 'list', ['payoutId' => 'po_1', 'limit' => 50], 'GET', 'payouts/po_1/transactions', ['limit' => 50]],
    'payout transactions paginate' => ['payoutTransactions', 'paginate', ['payoutId' => 'po_1', 'perPage' => 25], 'GET', 'payouts/po_1/transactions', ['limit' => 25]],
]);

it('sends lazy() arguments as PayRex parameters when the collection is iterated', function (string $resource, array $arguments, string $path, array $expected) {
    $fake = Payrex::fake();

    $items = Payrex::{$resource}()->lazy(...$arguments);

    expect($fake->recorded())->toBe([]);

    $items->all();

    expect($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('GET', $path))->toBeTrue()
        ->and($fake->recorded()[0]->params)->toEqual($expected);
})->with([
    'customers' => ['customers', ['chunkSize' => 50, 'email' => 'juan@example.com', 'name' => 'Juan', 'metadata' => ['tier' => 'gold']], 'customers', [
        'email' => 'juan@example.com',
        'name' => 'Juan',
        'metadata' => ['tier' => 'gold'],
        'limit' => 50,
    ]],
    'webhooks' => ['webhooks', ['url' => 'https://shop.test/payrex/webhook', 'description' => 'Orders'], 'webhooks', [
        'url' => 'https://shop.test/payrex/webhook',
        'description' => 'Orders',
        'limit' => 100,
    ]],
    'checkout sessions' => ['checkoutSessions', ['chunkSize' => 10], 'checkout_sessions', ['limit' => 10]],
    'billing statements' => ['billingStatements', [], 'billing_statements', ['limit' => 100]],
    'payout transactions' => ['payoutTransactions', ['payoutId' => 'po_1', 'chunkSize' => 25], 'payouts/po_1/transactions', ['limit' => 25]],
]);

it('lets a named argument win over the same key in the array', function () {
    $fake = Payrex::fake();

    Payrex::paymentIntents()->create(amount: 10000, params: ['amount' => 1, 'description' => 'From the array']);

    expect($fake->recorded()[0]['amount'])->toBe(10000)
        ->and($fake->recorded()[0]['description'])->toBe('From the array');
});

it('passes parameters it does not know through the array', function () {
    $fake = Payrex::fake();

    Payrex::paymentIntents()->create(10000, params: ['brand_new_parameter' => 'x']);

    expect($fake->recorded()[0]['brand_new_parameter'])->toBe('x')
        ->and($fake->recorded()[0]['amount'])->toBe(10000);
});

it('does not send a named argument that is null but does send an empty string', function () {
    $fake = Payrex::fake();

    Payrex::paymentIntents()->update('pi_1', amount: null, description: '');

    expect($fake->recorded()[0]->params)->toBe(['description' => '']);
});

it('takes required arguments first, then nullable named arguments, then the parameter array', function (string $class) {
    $problems = [];

    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        $parameters = $method->getParameters();
        $names = array_map(fn (ReflectionParameter $parameter) => $parameter->getName(), $parameters);
        $position = array_search('params', $names, true);

        if ($position === false) {
            continue;
        }

        if (! in_array(array_slice($names, $position + 1), [[], ['options']], true)) {
            $problems[] = "{$method->getName()}: \$params is not last";
        }

        if (! $parameters[$position]->isDefaultValueAvailable()) {
            $problems[] = "{$method->getName()}: \$params has no default";
        }

        $optionalSeen = false;

        foreach (array_slice($parameters, 0, $position) as $parameter) {
            $name = "{$method->getName()}: \${$parameter->getName()}";

            if (! $parameter->isDefaultValueAvailable()) {
                if ($optionalSeen) {
                    $problems[] = "{$name} is required after an optional argument";
                }

                if ($parameter->allowsNull()) {
                    $problems[] = "{$name} is required but nullable";
                }

                continue;
            }

            $optionalSeen = true;

            if (in_array($parameter->getName(), ['perPage', 'chunkSize'], true)) {
                continue;
            }

            if (! $parameter->allowsNull()) {
                $problems[] = "{$name} is optional but not nullable";
            }

            if ($parameter->getDefaultValue() !== null) {
                $problems[] = "{$name} does not default to null";
            }
        }
    }

    expect($problems)->toBe([]);
})->with([
    PaymentIntentResource::class,
    PaymentResource::class,
    RefundResource::class,
    SetupIntentResource::class,
    CustomerSessionResource::class,
    CustomerResource::class,
    CheckoutSessionResource::class,
    BillingStatementResource::class,
    BillingStatementLineItemResource::class,
    WebhookResource::class,
    PayoutTransactionResource::class,
]);

it('refuses a call without a required argument', function (Closure $call) {
    Payrex::fake();

    expect($call)->toThrow(ArgumentCountError::class);
    Payrex::assertNothingSent();
})->with([
    'payment intent create' => [fn () => Payrex::paymentIntents()->create(description: 'No amount')],
    'payment intent capture' => [fn () => Payrex::paymentIntents()->capture('pi_1')],
]);

it('sends every optional argument of every method under its PayRex name', function (string $class) {
    $samples = [
        'string' => 'text',
        'int' => 1_800_000_000,
        'array' => ['value'],
    ];
    $accessor = Str::camel(Str::plural(Str::beforeLast(class_basename($class), 'Resource')));
    $problems = [];

    foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if (! in_array('params', array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), $method->getParameters()), true)) {
            continue;
        }

        $required = [];
        $optional = [];

        foreach ($method->getParameters() as $parameter) {
            $type = $parameter->getType();
            $types = $type instanceof ReflectionUnionType
                ? array_map(fn (ReflectionNamedType $member): string => $member->getName(), $type->getTypes())
                : [$type->getName()];
            $sample = $samples[array_values(array_intersect(array_keys($samples), $types))[0]];

            if (! $parameter->isDefaultValueAvailable()) {
                $required[$parameter->getName()] = $sample;

                continue;
            }

            if ($parameter->allowsNull()) {
                $resource = array_values(array_filter($types, fn (string $name): bool => is_subclass_of($name, PayrexObject::class)))[0] ?? null;
                $optional[] = [$parameter->getName(), $sample, $sample];

                if ($resource !== null) {
                    $optional[] = [$parameter->getName(), $resource::from(['id' => 'id_from_object']), 'id_from_object'];
                }
            }
        }

        foreach ($optional as [$name, $argument, $expected]) {
            $fake = Payrex::fake();
            $result = Payrex::{$accessor}()->{$method->getName()}(...[...$required, $name => $argument]);

            if ($result instanceof LazyCollection) {
                $result->all();
            }

            if ((Arr::last($fake->recorded())->params[Str::snake($name)] ?? null) !== $expected) {
                $problems[] = "{$method->getName()}: \${$name} is not sent";
            }
        }
    }

    expect($problems)->toBe([]);
})->with([
    PaymentIntentResource::class,
    PaymentResource::class,
    RefundResource::class,
    SetupIntentResource::class,
    CustomerSessionResource::class,
    CustomerResource::class,
    CheckoutSessionResource::class,
    BillingStatementResource::class,
    BillingStatementLineItemResource::class,
    WebhookResource::class,
    PayoutTransactionResource::class,
]);
