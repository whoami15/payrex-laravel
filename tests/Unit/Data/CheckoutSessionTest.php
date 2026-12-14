<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\CheckoutSessionLineItem;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\SubmitType;

it('hydrates all properties from fixture', function () {
    $data = loadFixture('checkout_session/created.json');
    $session = CheckoutSession::from($data);

    expect($session->id)->toBe('cs_xxxxx')
        ->and($session->resource)->toBe('checkout_session')
        ->and($session->amount)->toBe(100000)
        ->and($session->clientSecret)->toBe('cs_xxxxx_secret_xxxxx')
        ->and($session->currency)->toBe('PHP')
        ->and($session->customerId)->toBeNull()
        ->and($session->customer)->toBeNull()
        ->and($session->customerReferenceId)->toBeNull()
        ->and($session->description)->toBe('Some description')
        ->and($session->url)->toBe('https://checkout.payrexhq.com/c/cs_xxxxx_secret_xxxxx')
        ->and($session->lineItems)->toHaveCount(2)
        ->and($session->successUrl)->toBe('http://some-url.com')
        ->and($session->cancelUrl)->toBe('http://some-url.com')
        ->and($session->paymentIntent)->toBeInstanceOf(PaymentIntent::class);

    /** @var PaymentIntent $paymentIntent */
    $paymentIntent = $session->paymentIntent;

    expect($paymentIntent->id)->toBe('pi_xxxxx')
        ->and($session->paymentMethods)->toBe(['card', 'gcash'])
        ->and($session->paymentMethodOptions?->toArray())->toBe(['card' => ['capture_type' => 'automatic']])
        ->and($session->billingDetailsCollection)->toBe(BillingDetailsCollection::Always)
        ->and($session->submitType)->toBe(SubmitType::Pay)
        ->and($session->statementDescriptor)->toBe('Override statement descriptor')
        ->and($session->expiresAt?->getTimestamp())->toBe(1721813375)
        ->and($session->livemode)->toBeFalse()
        ->and($session->metadata)->toBe([]);
});

it('casts status to CheckoutSessionStatus enum', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'resource' => 'checkout_session', 'status' => 'active']);
    expect($session->status)->toBe(CheckoutSessionStatus::Active);

    $session = CheckoutSession::from(['id' => 'cs_2', 'resource' => 'checkout_session', 'status' => 'completed']);
    expect($session->status)->toBe(CheckoutSessionStatus::Completed);

    $session = CheckoutSession::from(['id' => 'cs_3', 'resource' => 'checkout_session', 'status' => 'expired']);
    expect($session->status)->toBe(CheckoutSessionStatus::Expired);
});

it('returns null for unknown status values', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'resource' => 'checkout_session', 'status' => 'nonexistent']);

    expect($session->status)->toBeNull();
});

it('casts submitType to SubmitType enum', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'resource' => 'checkout_session', 'submit_type' => 'pay']);
    expect($session->submitType)->toBe(SubmitType::Pay);

    $session = CheckoutSession::from(['id' => 'cs_2', 'resource' => 'checkout_session', 'submit_type' => 'donate']);
    expect($session->submitType)->toBe(SubmitType::Donate);
});

it('returns null for unknown submitType values', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'resource' => 'checkout_session', 'submit_type' => 'nonexistent']);

    expect($session->submitType)->toBeNull();
});

it('hydrates customer as expanded Customer object', function () {
    $session = CheckoutSession::from([
        'id' => 'cs_1',
        'resource' => 'checkout_session',
        'customer_id' => 'cus_xxxxx',
        'customer' => [
            'id' => 'cus_xxxxx',
            'resource' => 'customer',
            'name' => 'Test Customer',
            'email' => 'test@example.com',
        ],
    ]);

    expect($session->customerId)->toBe('cus_xxxxx')
        ->and($session->customer)->toBeInstanceOf(Customer::class)
        ->and($session->customer->name)->toBe('Test Customer');
});

it('fills a nested customer that has no id from the sibling customer_id', function () {
    $session = CheckoutSession::from(loadFixture('checkout_session/with_customer_without_id.json'));

    expect($session->customerId)->toBe('cus_xxxxx')
        ->and($session->customer)->toBeInstanceOf(Customer::class)
        ->and($session->customer->id)->toBe('cus_xxxxx')
        ->and($session->customer->name)->toBe('Juan Dela Cruz')
        ->and($session->lineItems)->toHaveCount(2)
        ->and($session->lineItems[0])->toBeInstanceOf(CheckoutSessionLineItem::class)
        ->and($session->lineItems[0]->name)->toBe('Blue T-Shirt')
        ->and($session->lineItems[0]->amount)->toBe(10000)
        ->and($session->lineItems[0]->quantity)->toBe(2)
        ->and($session->paymentIntent)->toBeInstanceOf(PaymentIntent::class)
        ->and($session->paymentIntentId)->toBe('pi_xxxxx')
        ->and($session->submitType)->toBe(SubmitType::Pay)
        ->and($session->expiresAt?->getTimestamp())->toBe(1794646029)
        ->and($session->metadata)->toBe(['order_id' => '1001']);
});

it('skips nested line items that have no id instead of failing', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'line_items' => [
        ['id' => 'cs_li_1', 'name' => 'Kept'],
        ['name' => 'No id'],
        'not-an-array',
    ]]);

    expect($session->lineItems)->toHaveCount(1)
        ->and($session->lineItems[0]->name)->toBe('Kept');
});

it('skips nested line items whose id is empty or false instead of failing', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'line_items' => [
        ['id' => '', 'name' => 'Empty id'],
        ['id' => false, 'name' => 'False id'],
        ['id' => 'cs_li_1', 'name' => 'Kept'],
    ]]);

    expect($session->lineItems)->toHaveCount(1)
        ->and($session->lineItems[0]->name)->toBe('Kept');
});

it('keeps bare relation IDs', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'customer' => 'cus_1', 'payment_intent' => 'pi_1']);

    expect($session->customer)->toBeNull()
        ->and($session->customerId)->toBe('cus_1')
        ->and($session->paymentIntent)->toBeNull()
        ->and($session->paymentIntentId)->toBe('pi_1');
});

it('hydrates an unknown billing details collection value to null and keeps the raw value', function () {
    $session = CheckoutSession::from(['id' => 'cs_1', 'billing_details_collection' => 'sometimes']);

    expect($session->billingDetailsCollection)->toBeNull()
        ->and($session['billing_details_collection'])->toBe('sometimes');
});
