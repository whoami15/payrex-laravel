<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\CheckoutSessionLineItem;
use LegionHQ\LaravelPayrex\Data\PayrexObject;

it('hydrates a checkout session line item', function () {
    $item = CheckoutSessionLineItem::from(loadFixture('checkout_session/with_customer_without_id.json')['line_items'][1]);

    expect($item->id)->toBe('cs_li_xxxxx')
        ->and($item->name)->toBe('Shipping')
        ->and($item->amount)->toBe(5000)
        ->and($item->quantity)->toBe(1)
        ->and($item->description)->toBeNull()
        ->and($item->image)->toBeNull();
});

it('is resolved from its resource type', function () {
    expect(PayrexObject::constructFrom(['id' => 'cs_li_1', 'resource' => 'checkout_session_line_item']))
        ->toBeInstanceOf(CheckoutSessionLineItem::class);
});
