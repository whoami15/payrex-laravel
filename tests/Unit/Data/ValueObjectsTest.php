<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\CustomerSessionComponent;
use LegionHQ\LaravelPayrex\Data\NextAction;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentError;
use LegionHQ\LaravelPayrex\Data\PaymentMethodDetails;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\PayoutDestination;
use LegionHQ\LaravelPayrex\Data\QrPhDetails;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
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

it('keeps ArrayAccess and toArray() in sync on write-capable value objects and normalizes enums inside nested arrays', function () {
    $address = new Address(line1: '123 Ayala Ave', city: 'Makati', country: 'PH');
    expect(isset($address['line1']))->toBeTrue()
        ->and($address['line1'])->toBe('123 Ayala Ave')
        ->and($address->toArray())->toBe(['line1' => '123 Ayala Ave', 'city' => 'Makati', 'country' => 'PH']);

    $billing = BillingDetails::make(
        phone: '+639171234567',
        address: ['line1' => '123 Ayala', 'city' => 'Makati', 'country' => 'PH'],
    );
    expect($billing['phone'])->toBe('+639171234567')
        ->and($billing['address']['city'])->toBe('Makati')
        ->and($billing->toArray())->toBe([
            'phone' => '+639171234567',
            'address' => ['line1' => '123 Ayala', 'city' => 'Makati', 'country' => 'PH'],
        ]);

    // Enum cases inside nested arrays must hydrate typed properties AND serialize to plain strings
    $options = PaymentMethodOptions::make(
        card: ['capture_type' => CaptureType::Manual, 'allowed_funding' => ['credit']],
        bdoInstallment: ['installment_types' => [InstallmentType::Zero], 'payment_terms' => ['3', 6]],
    );

    expect($options->card?->captureType)->toBe(CaptureType::Manual)
        ->and($options->bdoInstallment?->installmentTypes)->toBe(['zero'])
        ->and($options->bdoInstallment?->installmentTypes())->toBe([InstallmentType::Zero])
        ->and($options->bdoInstallment?->paymentTerms)->toBe([3, 6])
        ->and($options->toArray())->toBe([
            'card' => ['capture_type' => 'manual', 'allowed_funding' => ['credit']],
            'bdo_installment' => ['installment_types' => ['zero'], 'payment_terms' => [3, 6]],
        ])
        ->and($options['card']['capture_type'])->toBe('manual');

    // CardOptions::make() is strictly write-safe (omits read-only request_three_d_secure),
    // while direct constructor instantiation syncs all passed properties consistently with BillingDetails
    expect(CardOptions::make(captureType: CaptureType::Manual)->toArray())->toBe(['capture_type' => 'manual']);
    $cardOptions = new CardOptions(captureType: CaptureType::Manual, requestThreeDSecure: 'any');
    expect($cardOptions->requestThreeDSecure)->toBe('any')
        ->and($cardOptions->toArray())->toBe(['capture_type' => 'manual', 'request_three_d_secure' => 'any']);

    $settings = PaymentSettings::make(
        [PaymentMethodType::Card, PaymentMethodType::GCash],
        ['card' => ['capture_type' => CaptureType::Manual]],
    );
    expect($settings->paymentMethods)->toBe(['card', 'gcash'])
        ->and($settings->paymentMethodOptions?->card?->captureType)->toBe(CaptureType::Manual)
        ->and($settings->toArray())->toBe([
            'payment_methods' => ['card', 'gcash'],
            'payment_method_options' => ['card' => ['capture_type' => 'manual']],
        ]);
});

it('hydrates QrPhDetails, PageSessionCustomField, PageSessionLineItem, and CardDetails', function () {
    $payment = Payment::from([
        'id' => 'pay_qrph_pages',
        'status' => 'paid',
        'amount' => 25000,
        'origin' => 'pages',
        'payment_method' => [
            'type' => 'qrph',
            'qrph' => [
                'account_name' => 'Juan Dela Cruz',
                'last4_account_number' => '4321',
                'account_institution' => 'GXCHPHM2XXX',
                'account_institution_name' => 'GCash',
            ],
        ],
        'page_session' => [
            'custom_fields' => [
                ['id' => 'cf_1', 'name' => 'T-Shirt Size', 'value' => 'Large'],
            ],
            'line_items' => [
                [
                    'id' => 'ps_li_1',
                    'price_id' => 'price_1',
                    'price_amount' => 12500,
                    'price_description' => 'Standard Tee',
                    'product_id' => 'prod_1',
                    'product_name' => 'PayRex Hoodie',
                    'product_description' => 'Cotton blend',
                    'quantity' => '2',
                    'total_amount' => 25000,
                ],
            ],
        ],
    ]);

    expect($payment->paymentMethodType())->toBe(PaymentMethodType::QrPh)
        ->and($payment->card())->toBeNull()
        ->and($payment->qrph())->toBeInstanceOf(QrPhDetails::class)
        ->and($payment->qrph()?->accountInstitutionName)->toBe('GCash')
        ->and($payment->pageSessionCustomFields())->toHaveCount(1)
        ->and($payment->pageSessionCustomFields()[0]->value)->toBe('Large')
        ->and($payment->pageSessionLineItems())->toHaveCount(1)
        ->and($payment->pageSessionLineItems()[0]->quantity)->toBe(2);
});
