<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\CustomerSessionComponent;
use LegionHQ\LaravelPayrex\Data\NextAction;
use LegionHQ\LaravelPayrex\Data\PaymentError;
use LegionHQ\LaravelPayrex\Data\PaymentMethodDetails;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\PayoutDestination;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;

it('hydrates billing details with a nested address', function () {
    $billing = BillingDetails::from([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'phone' => null,
        'address' => ['line1' => '123 Ayala Avenue', 'line2' => null, 'city' => 'Makati', 'state' => 'Metro Manila', 'postal_code' => '1226', 'country' => 'PH'],
    ]);

    expect($billing->name)->toBe('Juan Dela Cruz')
        ->and($billing->phone)->toBeNull()
        ->and($billing->address)->toBeInstanceOf(Address::class)
        ->and($billing->address->postalCode)->toBe('1226')
        ->and($billing['address']['city'])->toBe('Makati');
});

it('hydrates billing details without an address', function () {
    expect(BillingDetails::from(['phone' => '09170000000'])->address)->toBeNull();
});

it('hydrates a next action', function () {
    $action = NextAction::from(['type' => 'redirect', 'redirect_url' => 'https://my-application/redirect']);

    expect($action->type)->toBe('redirect')
        ->and($action->redirectUrl)->toBe('https://my-application/redirect')
        ->and($action['redirect_url'])->toBe('https://my-application/redirect');
});

it('hydrates a payment error', function () {
    $error = PaymentError::from(['code' => 'card_declined', 'detail' => 'The card was declined.']);

    expect($error->code)->toBe('card_declined')->and($error->detail)->toBe('The card was declined.');
});

it('hydrates payment method options down to the card options', function () {
    $options = PaymentMethodOptions::from(['card' => [
        'capture_type' => 'manual',
        'allowed_bins' => ['411111'],
        'request_three_d_secure' => 'any',
    ]]);

    expect($options->card)->toBeInstanceOf(CardOptions::class)
        ->and($options->card->captureType)->toBe(CaptureType::Manual)
        ->and($options->card->allowedBins)->toBe(['411111'])
        ->and($options->card->allowedFunding)->toBe([])
        ->and($options->card->requestThreeDSecure)->toBe('any')
        ->and(PaymentMethodOptions::from([])->card)->toBeNull();
});

it('hydrates payment settings', function () {
    $settings = PaymentSettings::from(['payment_methods' => ['card', 'gcash']]);

    expect($settings->paymentMethods)->toBe(['card', 'gcash'])->and($settings->paymentMethodOptions)->toBeNull();
});

it('types the payment method and leaves its details reachable by key', function () {
    $details = PaymentMethodDetails::from(['type' => 'card', 'card' => ['first6' => '424242', 'last4' => '4242', 'brand' => 'visa']]);

    expect($details->type)->toBe(PaymentMethodType::Card)
        ->and($details['card']['last4'])->toBe('4242')
        ->and(PaymentMethodDetails::from(['type' => 'brand_new'])->type)->toBeNull();
});

it('hydrates a payout destination', function () {
    $destination = PayoutDestination::from(['account_name' => 'My Company XYZ', 'account_number' => '123123217362122', 'bank_name' => 'My Test Bank']);

    expect($destination->accountName)->toBe('My Company XYZ')
        ->and($destination->accountNumber)->toBe('123123217362122')
        ->and($destination->bankName)->toBe('My Test Bank');
});

it('hydrates a customer session component', function () {
    $component = CustomerSessionComponent::from(['component' => 'payment_element', 'feature' => 'payment_method_save', 'value' => 'enabled']);

    expect($component->component)->toBe('payment_element')
        ->and($component->feature)->toBe('payment_method_save')
        ->and($component->value)->toBe('enabled');
});
