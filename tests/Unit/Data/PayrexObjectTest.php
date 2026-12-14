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

final readonly class RelationProbe extends PayrexObject
{
    public function __construct(
        array $attributes,
        public ?Customer $customer = null,
        public ?string $customerId = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
        );
    }
}

it('hydrates common properties from attributes', function () {
    $obj = new PayrexObject([
        'id' => 'obj_123',
        'resource' => 'test_object',
        'livemode' => false,
        'metadata' => ['key' => 'value'],
        'created_at' => 1700000000,
        'updated_at' => 1700000100,
    ]);

    expect($obj->id)->toBe('obj_123')
        ->and($obj->resource)->toBe('test_object')
        ->and($obj->livemode)->toBeFalse()
        ->and($obj->metadata)->toBe(['key' => 'value'])
        ->and($obj->createdAt?->getTimestamp())->toBe(1700000000)
        ->and($obj->updatedAt?->getTimestamp())->toBe(1700000100);
});

it('gives a raw attribute by array access, and null for one it does not have', function () {
    $obj = new PayrexObject([
        'id' => 'obj_123',
        'resource' => 'test',
        'nested' => ['foo' => 'bar'],
    ]);

    expect(isset($obj['id']))->toBeTrue()
        ->and($obj['id'])->toBe('obj_123')
        ->and($obj['nested']['foo'])->toBe('bar')
        ->and(isset($obj['nonexistent']))->toBeFalse()
        ->and($obj['nonexistent'])->toBeNull();
});

it('throws LogicException on ArrayAccess mutation', function () {
    $obj = new PayrexObject(['id' => 'obj_123', 'resource' => 'test']);

    $obj['id'] = 'changed';
})->throws(LogicException::class, 'PayRex data objects are immutable.');

it('throws LogicException on ArrayAccess unset', function () {
    $obj = new PayrexObject(['id' => 'obj_123', 'resource' => 'test']);

    unset($obj['id']);
})->throws(LogicException::class, 'PayRex data objects are immutable.');

it('serializes to the raw attributes array', function () {
    $attributes = ['id' => 'obj_123', 'resource' => 'test', 'extra' => 'field'];
    $obj = new PayrexObject($attributes);

    expect($obj->toArray())->toBe($attributes)
        ->and(json_encode($obj))->toBe(json_encode($attributes));
});

it('creates from constructor', function () {
    $obj = new PayrexObject(['id' => 'obj_456', 'resource' => 'test']);

    expect($obj)->toBeInstanceOf(PayrexObject::class)
        ->and($obj->id)->toBe('obj_456');
});

it('defaults resource to null when missing', function () {
    $obj = new PayrexObject(['id' => 'obj_123']);

    expect($obj->resource)->toBeNull();
});

it('defaults livemode to null when missing', function () {
    $obj = new PayrexObject(['id' => 'obj_123', 'resource' => 'test']);

    expect($obj->livemode)->toBeNull()
        ->and($obj->metadata)->toBe([])
        ->and($obj->createdAt)->toBeNull()
        ->and($obj->updatedAt)->toBeNull();
});

it('resolves each resource type to the correct DTO class', function (string $resourceType, string $expectedClass) {
    $obj = PayrexObject::constructFrom(['id' => 'test_123', 'resource' => $resourceType]);

    expect($obj)->toBeInstanceOf($expectedClass);
})->with([
    ['payment_intent', PaymentIntent::class],
    ['payment', Payment::class],
    ['checkout_session', CheckoutSession::class],
    ['refund', Refund::class],
    ['customer', Customer::class],
    ['billing_statement', BillingStatement::class],
    ['billing_statement_line_item', BillingStatementLineItem::class],
    ['payout', Payout::class],
    ['payout_transaction', PayoutTransaction::class],
    ['webhook', WebhookEndpoint::class],
    ['customer_session', CustomerSession::class],
    ['setup_intent', SetupIntent::class],
    ['payment_method', PaymentMethod::class],
]);

it('falls back to PayrexObject for unknown resource types', function () {
    $obj = PayrexObject::constructFrom(['id' => 'unk_123', 'resource' => 'unknown_type']);

    expect($obj)->toBeInstanceOf(PayrexObject::class)
        ->and($obj->id)->toBe('unk_123');
});

it('falls back to PayrexObject when resource key is missing', function () {
    $obj = PayrexObject::constructFrom(['id' => 'no_resource', 'resource' => '']);

    expect($obj)->toBeInstanceOf(PayrexObject::class)
        ->and($obj->id)->toBe('no_resource');
});

it('requires an id', function () {
    PayrexObject::from(['resource' => 'payment_intent']);
})->throws(InvalidArgumentException::class, 'A PayRex resource requires an "id" attribute.');

it('hydrates the common properties into typed values', function () {
    $object = PayrexObject::from([
        'id' => 'pi_1',
        'resource' => 'payment_intent',
        'livemode' => false,
        'metadata' => null,
        'created_at' => 1794549248,
        'updated_at' => 0,
    ]);

    expect($object->id)->toBe('pi_1')
        ->and($object->metadata)->toBe([])
        ->and($object->createdAt?->getTimestamp())->toBe(1794549248)
        ->and($object->updatedAt)->toBeNull();
});

it('resolves a related object and its ID', function (array $payload, ?string $expectedName, ?string $expectedId) {
    $probe = RelationProbe::from(['id' => 'x_1'] + $payload);

    expect($probe->customer?->name)->toBe($expectedName)
        ->and($probe->customer?->id)->toBe($expectedName === null ? null : $expectedId)
        ->and($probe->customerId)->toBe($expectedId);
})->with([
    'nested object with id' => [['customer' => ['id' => 'cus_1', 'name' => 'Juan']], 'Juan', 'cus_1'],
    'bare id string' => [['customer' => 'cus_2'], null, 'cus_2'],
    'nested object without id, sibling id' => [['customer' => ['name' => 'Juan'], 'customer_id' => 'cus_3'], 'Juan', 'cus_3'],
    'nested object without any id' => [['customer' => ['name' => 'Juan']], null, null],
    'null with sibling id' => [['customer' => null, 'customer_id' => 'cus_4'], null, 'cus_4'],
    'absent' => [[], null, null],
]);

it('takes the ID of a relation from the sibling field when the relation itself is empty or a flag', function (mixed $customer) {
    expect(PaymentIntent::from(['id' => 'pi_1', 'customer' => $customer, 'customer_id' => 'cus_1'])->customerId)->toBe('cus_1');
})->with(['empty text' => '', 'true' => true, 'null' => null]);
