<?php

declare(strict_types=1);

use LegionHQ\LaravelPayrex\Data\PaymentMethod;

it('hydrates without details or billing details', function () {
    $method = PaymentMethod::from(['id' => 'pm_1', 'type' => 'brand_new', 'details' => null]);

    expect($method->type)->toBeNull()
        ->and($method['type'])->toBe('brand_new')
        ->and($method->details)->toBe([])
        ->and($method->billingDetails)->toBeNull();
});
