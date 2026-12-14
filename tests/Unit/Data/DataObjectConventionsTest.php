<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\PayrexObject;

function dataObjectClasses(): array
{
    return collect(glob(__DIR__.'/../../../src/Data/*.php'))
        ->map(fn (string $path) => 'LegionHQ\\LaravelPayrex\\Data\\'.basename($path, '.php'))
        ->filter(fn (string $class) => is_subclass_of($class, DataObject::class))
        ->values()
        ->all();
}

it('exposes no union-typed properties', function () {
    $offenders = [];

    foreach (dataObjectClasses() as $class) {
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if ($property->getType() instanceof ReflectionUnionType) {
                $offenders[] = "{$class}::\${$property->getName()}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('never makes an array property nullable', function () {
    $offenders = [];

    foreach (dataObjectClasses() as $class) {
        foreach ((new ReflectionClass($class))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            $type = $property->getType();

            if (! $type instanceof ReflectionNamedType) {
                continue;
            }

            if ($type->getName() !== 'array') {
                continue;
            }

            if ($type->allowsNull()) {
                $offenders[] = "{$class}::\${$property->getName()}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

it('registers every concrete PayrexObject subclass except DeletedResource in RESOURCE_MAP', function () {
    $map = (new ReflectionClass(PayrexObject::class))->getConstant('RESOURCE_MAP');

    $concreteResources = collect(dataObjectClasses())
        ->filter(fn (string $class) => is_subclass_of($class, PayrexObject::class) && $class !== DeletedResource::class)
        ->values()
        ->all();

    expect(array_values($map))->toEqualCanonicalizing($concreteResources);
});

it('hydrates every concrete DataObject tolerantly when given garbage field types', function () {
    $garbagePayload = [
        'id' => 'res_fuzz_1',
        'resource' => ['not-a-string'],
        'livemode' => 'not-a-bool',
        'amount' => ['not-an-int'],
        'amount_received' => INF,
        'amount_capturable' => NAN,
        'amount_refunded' => 'not-numeric',
        'fee' => true,
        'net_amount' => false,
        'consolidated_net_amount' => ['x'],
        'unit_price' => 'abc',
        'quantity' => ['1'],
        'currency' => ['PHP'],
        'status' => ['unknown'],
        'type' => 12345,
        'capture_type' => 99,
        'submit_type' => ['pay'],
        'billing_details_collection' => 1,
        'origin' => false,
        'reason' => ['bad'],
        'usage' => 42,
        'customer' => ['no-id' => true],
        'payment_intent' => 'not-an-object',
        'latest_payment' => 123,
        'payment_method' => 'scalar',
        'payment_methods' => ['card', 123, null, ['nested']],
        'payment_method_options' => 'invalid',
        'payment_settings' => 42,
        'billing' => ['phone' => ['not-scalar'], 'address' => 'bad'],
        'address' => 999,
        'card' => 'invalid',
        'bdo_installment' => 'invalid',
        'qrph' => 'invalid',
        'next_action' => ['redirect_url' => ['bad']],
        'last_payment_error' => ['code' => 123, 'detail' => false],
        'destination' => 42,
        'line_items' => ['not-a-list' => ['id' => 'li_1'], 0 => 'scalar', 1 => ['no_id' => true]],
        'components' => ['associative' => ['component' => 'x']],
        'events' => ['payment_intent.succeeded', 42, null],
        'metadata' => ['ok' => 'yes', 'flag' => true, 'drop' => ['nested']],
        'page_session' => ['custom_fields' => ['bad_key' => ['name' => 'x']], 'line_items' => 'bad'],
        'created_at' => 'not-a-timestamp',
        'updated_at' => -10,
        'expires_at' => INF,
        'expired_at' => '9999999999999999999999999999999',
        'due_at' => 0,
        'finalized_at' => false,
        'capture_before_at' => ['bad'],
    ];

    foreach (dataObjectClasses() as $class) {
        if ((new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        $dto = $class::from($garbagePayload);
        expect($dto)->toBeInstanceOf($class);
    }
});

it('keeps the array a value object was read from exactly as it is', function () {
    $rawAddress = ['postal_code' => 1226, 'line1' => '123 Ayala', 5 => 'numeric-key'];
    $address = Address::from($rawAddress);
    expect($address->postalCode)->toBe('1226')
        ->and($address->toArray())->toBe($rawAddress)
        ->and($address['postal_code'])->toBe(1226)
        ->and($address[5])->toBe('numeric-key');

    $rawCard = ['capture_type' => 'manual', 'allowed_bins' => ['411111', 999], 'request_three_d_secure' => 'any', 7 => 'keep'];
    $card = CardOptions::from($rawCard);
    expect($card->allowedBins)->toBe(['411111'])
        ->and($card->toArray())->toBe($rawCard);

    $rawBdo = ['installment_types' => ['regular', 123], 'payment_terms' => ['3', 'bad'], 9 => 'keep'];
    $bdo = BdoInstallmentOptions::from($rawBdo);
    expect($bdo->installmentTypes)->toBe(['regular'])
        ->and($bdo->paymentTerms)->toBe([3])
        ->and($bdo->toArray())->toBe($rawBdo);

    $rawBilling = ['name' => 'Juan', 'phone' => null, 'address' => $rawAddress, 3 => 'keep'];
    expect(BillingDetails::from($rawBilling)->toArray())->toBe($rawBilling);

    $rawOptions = ['card' => $rawCard, 'bdo_installment' => $rawBdo, 4 => 'keep'];
    expect(PaymentMethodOptions::from($rawOptions)->toArray())->toBe($rawOptions);

    $rawSettings = ['payment_methods' => ['card', 42], 'payment_method_options' => $rawOptions, 8 => 'keep'];
    expect(PaymentSettings::from($rawSettings)->toArray())->toBe($rawSettings);
});

it('keeps a field the package does not know readable by its key', function () {
    foreach (dataObjectClasses() as $class) {
        if ((new ReflectionClass($class))->isAbstract()) {
            continue;
        }

        $object = $class::from(['id' => 'res_1', 'brand_new_field' => 'kept']);

        expect($object['brand_new_field'])->toBe('kept', $class)
            ->and($object->toArray())->toBe(['id' => 'res_1', 'brand_new_field' => 'kept'], $class);
    }
});
