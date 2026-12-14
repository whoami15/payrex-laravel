<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Data\RawResponse;

it('exposes the decoded body', function () {
    $response = RawResponse::from(['id' => 'plink_1', 'resource' => 'payment_link', 'url' => 'https://pay.test/l/1']);

    expect($response['url'])->toBe('https://pay.test/l/1')
        ->and($response->toArray())->toBe(['id' => 'plink_1', 'resource' => 'payment_link', 'url' => 'https://pay.test/l/1'])
        ->and(RawResponse::from([])->toArray())->toBe([]);
});

it('converts to the typed data object when the resource type is known', function () {
    $object = RawResponse::from(loadFixture('payment_intent/created.json'))->toObject();

    expect($object)->toBeInstanceOf(PaymentIntent::class)
        ->and($object->id)->toBe('pi_xxxxx');
});

it('converts to a generic object when the resource type is unknown', function () {
    $object = RawResponse::from(['id' => 'plink_1', 'resource' => 'payment_link', 'url' => 'https://pay.test/l/1'])->toObject();

    expect($object::class)->toBe(PayrexObject::class)
        ->and($object->id)->toBe('plink_1')
        ->and($object['url'])->toBe('https://pay.test/l/1');
});

it('refuses to convert a body without an id to an object', function () {
    RawResponse::from([])->toObject();
})->throws(InvalidArgumentException::class, 'A PayRex resource requires an "id" attribute.');

it('converts a list to a collection of typed items', function () {
    $collection = RawResponse::from(loadFixture('customer/list.json'))->toCollection();

    expect($collection)->toBeInstanceOf(PayrexCollection::class)
        ->and($collection->hasMore)->toBeFalse()
        ->and($collection->data)->toHaveCount(2)
        ->and($collection->data[0])->toBeInstanceOf(Customer::class);
});

it('converts a list of unknown resources to generic items, and an empty list to an empty collection', function () {
    $collection = RawResponse::from(['resource' => 'list', 'has_more' => true, 'data' => [['id' => 'plink_1', 'resource' => 'payment_link']]])->toCollection();

    expect($collection->data[0]::class)->toBe(PayrexObject::class)
        ->and($collection->hasMore)->toBeTrue()
        ->and(RawResponse::from(['resource' => 'list', 'data' => []])->toCollection()->data)->toBe([])
        ->and(RawResponse::from([])->toCollection()->data)->toBe([]);
});
