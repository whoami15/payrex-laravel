<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;

it('hydrates all properties from fixture', function () {
    $data = loadFixture('billing_statement/finalized.json');
    $statement = BillingStatement::from($data);

    expect($statement->id)->toBe('bstm_xxxxx')
        ->and($statement->resource)->toBe('billing_statement')
        ->and($statement->amount)->toBe(100000)
        ->and($statement->currency)->toBe('PHP')
        ->and($statement->customerId)->toBe('cus_xxxxx')
        ->and($statement->status)->toBe(BillingStatementStatus::Open)
        ->and($statement->description)->toBeNull()
        ->and($statement->billingStatementUrl)->toStartWith('https://bill.payrexhq.com/')
        ->and($statement->billingDetailsCollection)->toBe(BillingDetailsCollection::Always)
        ->and($statement->billingStatementMerchantName)->toBeNull()
        ->and($statement->billingStatementNumber)->toBe('A3EAXLGV-0001')
        ->and($statement->finalizedAt?->getTimestamp())->toBe(1721727000)
        ->and($statement->statementDescriptor)->toBeNull()
        ->and($statement->dueAt?->getTimestamp())->toBe(1721813375)
        ->and($statement->lineItems)->toHaveCount(2)
        ->and($statement->lineItems[0])->toBeInstanceOf(BillingStatementLineItem::class)
        ->and($statement->lineItems[0]->description)->toBe('Product X')
        ->and($statement->lineItems[0]->unitPrice)->toBe(10000)
        ->and($statement->lineItems[0]->quantity)->toBe(5)
        ->and($statement->customer)->toBeInstanceOf(Customer::class)
        ->and($statement->paymentIntent)->toBeInstanceOf(PaymentIntent::class);

    /** @var Customer $customer */
    $customer = $statement->customer;

    /** @var PaymentIntent $paymentIntent */
    $paymentIntent = $statement->paymentIntent;

    expect($customer->id)->toBe('cus_xxxxx')
        ->and($paymentIntent->id)->toBe('pi_xxxxx')
        ->and($statement->paymentSettings?->toArray())->toBe(['payment_methods' => ['card', 'gcash']])
        ->and($statement->livemode)->toBeFalse()
        ->and($statement->metadata)->toBe([]);
});

it('casts status to BillingStatementStatus enum', function () {
    expect((BillingStatement::from(['id' => 'bs_1', 'resource' => 'billing_statement', 'status' => 'draft']))->status)->toBe(BillingStatementStatus::Draft)
        ->and((BillingStatement::from(['id' => 'bs_2', 'resource' => 'billing_statement', 'status' => 'open']))->status)->toBe(BillingStatementStatus::Open)
        ->and((BillingStatement::from(['id' => 'bs_3', 'resource' => 'billing_statement', 'status' => 'paid']))->status)->toBe(BillingStatementStatus::Paid)
        ->and((BillingStatement::from(['id' => 'bs_4', 'resource' => 'billing_statement', 'status' => 'void']))->status)->toBe(BillingStatementStatus::Void)
        ->and((BillingStatement::from(['id' => 'bs_5', 'resource' => 'billing_statement', 'status' => 'uncollectible']))->status)->toBe(BillingStatementStatus::Uncollectible);
});

it('returns null for unknown status values', function () {
    $statement = BillingStatement::from(['id' => 'bs_1', 'resource' => 'billing_statement', 'status' => 'nonexistent']);

    expect($statement->status)->toBeNull();
});

it('defaults setupFutureUsage to null when missing', function () {
    $statement = BillingStatement::from(['id' => 'bs_1', 'resource' => 'billing_statement']);

    expect($statement->setupFutureUsage)->toBeNull();
});

it('hydrates customer as string ID when not expanded', function () {
    $statement = BillingStatement::from([
        'id' => 'bs_1',
        'resource' => 'billing_statement',
        'customer' => 'cus_1',
    ]);

    expect($statement->customer)->toBeNull()
        ->and($statement->customerId)->toBe('cus_1');
});

it('hydrates paymentIntent as string ID when not expanded', function () {
    $statement = BillingStatement::from([
        'id' => 'bs_1',
        'resource' => 'billing_statement',
        'payment_intent' => 'pi_1',
    ]);

    expect($statement->paymentIntent)->toBeNull()
        ->and($statement->paymentIntentId)->toBe('pi_1');
});

it('hydrates a real open billing statement with partial nested objects', function () {
    $statement = BillingStatement::from(loadFixture('billing_statement/open.json'));

    expect($statement->status)->toBe(BillingStatementStatus::Open)
        ->and($statement->amount)->toBe(99900)
        ->and($statement->billingStatementNumber)->toBe('QTC86RKZ-0001')
        ->and($statement->dueAt?->getTimestamp())->toBe(1774396800)
        ->and($statement->finalizedAt?->getTimestamp())->toBe(1774332976)
        ->and($statement->customerId)->toBe('cus_xxxxx')
        ->and($statement->customer?->name)->toBe('Ana Garcia')
        ->and($statement->customer?->currency)->toBeNull()
        ->and($statement->paymentIntent)->toBeInstanceOf(PaymentIntent::class)
        ->and($statement->paymentIntent->amount)->toBeNull()
        ->and($statement->paymentIntent->status)->toBe(PaymentIntentStatus::AwaitingPaymentMethod)
        ->and($statement->paymentIntentId)->toBe('pi_xxxxx')
        ->and($statement->paymentSettings?->paymentMethods)->toBe(['bdo_installment', 'card', 'gcash', 'maya', 'qrph'])
        ->and($statement->lineItems[0]->unitPrice)->toBe(99900);
});

it('treats zero timestamps on a draft as unset', function () {
    $statement = BillingStatement::from(['id' => 'bstm_1', 'due_at' => 0, 'finalized_at' => 0]);

    expect($statement->dueAt)->toBeNull()
        ->and($statement->finalizedAt)->toBeNull()
        ->and($statement->lineItems)->toBe([])
        ->and($statement->paymentSettings)->toBeNull();
});

it('can be finalized once a draft has a line item and a due date', function (array $attributes, bool $canBeFinalized) {
    $statement = BillingStatement::from([
        'id' => 'bstm_1',
        'status' => 'draft',
        'due_at' => 1774396800,
        'line_items' => [['id' => 'bstm_li_1']],
        ...$attributes,
    ]);

    expect($statement->canBeFinalized())->toBe($canBeFinalized);
})->with([
    'complete draft' => [[], true],
    'no due date' => [['due_at' => null], false],
    'no line items' => [['line_items' => []], false],
    'finalized already' => [['status' => 'open'], false],
]);

it('skips nested line items that have no usable id instead of failing', function () {
    $statement = BillingStatement::from(['id' => 'bstm_1', 'line_items' => [
        ['description' => 'No id'],
        ['id' => '', 'description' => 'Empty id'],
        ['id' => false, 'description' => 'False id'],
        ['id' => 'bstm_li_1', 'description' => 'Kept'],
    ]]);

    expect($statement->lineItems)->toHaveCount(1)
        ->and($statement->lineItems[0])->toBeInstanceOf(BillingStatementLineItem::class)
        ->and($statement->lineItems[0]->description)->toBe('Kept');
});

it('keeps the bare latest payment ID inside a paid statement', function () {
    $statement = BillingStatement::from(loadFixture('webhooks/billing_statement.paid.json')['data']);

    expect($statement->paymentIntent?->latestPayment)->toBeNull()
        ->and($statement->paymentIntent?->latestPaymentId)->toBe('pay_xxxxx');
});
