<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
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

it('turns enums inside the arrays given to a value object into text', function () {
    $options = PaymentMethodOptions::make(
        card: ['capture_type' => CaptureType::Manual, 'allowed_funding' => ['credit']],
        bdoInstallment: ['installment_types' => [InstallmentType::Zero], 'payment_terms' => ['3', 6]],
    );

    expect($options->toArray())->toBe([
        'card' => ['capture_type' => 'manual', 'allowed_funding' => ['credit']],
        'bdo_installment' => ['installment_types' => ['zero'], 'payment_terms' => ['3', 6]],
    ])
        ->and($options->card?->captureType)->toBe(CaptureType::Manual)
        ->and($options->bdoInstallment?->installmentTypes)->toBe(['zero'])
        ->and($options->bdoInstallment?->paymentTerms)->toBe([3, 6]);
});

it('reads the QR Ph account a payment came from', function () {
    $payment = Payment::from(['id' => 'pay_1', 'payment_method' => [
        'type' => 'qrph',
        'qrph' => [
            'account_name' => 'Juan Dela Cruz',
            'last4_account_number' => '4321',
            'account_institution' => 'GXCHPHM2XXX',
            'account_institution_name' => 'GCash',
        ],
    ]]);

    expect($payment->paymentMethodType())->toBe(PaymentMethodType::QrPh)
        ->and($payment->qrph())->toBeInstanceOf(QrPhDetails::class)
        ->and($payment->qrph()?->accountInstitutionName)->toBe('GCash')
        ->and($payment->card())->toBeNull();
});

it('reads the custom fields and line items of a payment made on a PayRex page', function () {
    $payment = Payment::from(['id' => 'pay_1', 'origin' => 'pages', 'page_session' => [
        'custom_fields' => [['id' => 'cf_1', 'name' => 'T-Shirt Size', 'value' => 'Large']],
        'line_items' => [[
            'id' => 'ps_li_1',
            'price_id' => 'price_1',
            'price_amount' => 12500,
            'price_description' => 'Standard Tee',
            'product_id' => 'prod_1',
            'product_name' => 'PayRex Hoodie',
            'product_description' => 'Cotton blend',
            'quantity' => '2',
            'total_amount' => 25000,
        ]],
    ]]);

    expect($payment->pageSessionCustomFields())->toHaveCount(1)
        ->and($payment->pageSessionCustomFields()[0]->value)->toBe('Large')
        ->and($payment->pageSessionLineItems())->toHaveCount(1)
        ->and($payment->pageSessionLineItems()[0]->quantity)->toBe(2);
});

it('takes BDO installment options as enums, text and numbers', function () {
    $options = BdoInstallmentOptions::make([InstallmentType::Zero, 'regular'], [3, '6']);

    expect($options->toArray())->toBe(['installment_types' => ['zero', 'regular'], 'payment_terms' => [3, '6']])
        ->and($options->paymentTerms)->toBe([3, 6])
        ->and(BdoInstallmentOptions::make()->toArray())->toBe([]);
});

it('sends every field given to a value object', function () {
    $address = Address::make(line1: '1 Ayala Ave', line2: 'Unit 2', city: 'Makati', state: 'Metro Manila', postalCode: '1200', country: 'PH');
    $card = CardOptions::make(captureType: 'manual', allowedBins: [3 => '411111'], allowedFunding: [5 => 'credit']);
    $options = PaymentMethodOptions::make(card: $card, bdoInstallment: ['payment_terms' => [3]]);

    expect($address->toArray())->toBe([
        'line1' => '1 Ayala Ave',
        'line2' => 'Unit 2',
        'city' => 'Makati',
        'state' => 'Metro Manila',
        'postal_code' => '1200',
        'country' => 'PH',
    ])
        ->and(BillingDetails::make(phone: '0917', address: $address)->toArray())->toBe(['phone' => '0917', 'address' => $address->toArray()])
        ->and($card->toArray())->toBe(['capture_type' => 'manual', 'allowed_bins' => ['411111'], 'allowed_funding' => ['credit']])
        ->and(PaymentSettings::make([PaymentMethodType::Card, 'gcash'], $options)->toArray())->toBe([
            'payment_methods' => ['card', 'gcash'],
            'payment_method_options' => ['card' => $card->toArray(), 'bdo_installment' => ['payment_terms' => [3]]],
        ]);
});

it('leaves out a nested value object that is empty', function () {
    expect(BillingDetails::make(phone: '0917', address: Address::make())->toArray())->toBe(['phone' => '0917'])
        ->and(PaymentMethodOptions::make(card: CardOptions::make(), bdoInstallment: BdoInstallmentOptions::make())->toArray())->toBe([])
        ->and(PaymentSettings::make(['card'], PaymentMethodOptions::make())->toArray())->toBe(['payment_methods' => ['card']]);
});

it('keeps a list in order when it skips a member it cannot read', function () {
    expect(BdoInstallmentOptions::from(['payment_terms' => ['soon', 3]])->paymentTerms)->toBe([3])
        ->and(PaymentSettings::from(['payment_methods' => ['future_type', 'gcash']])->paymentMethodTypes())->toBe([PaymentMethodType::GCash]);
});
