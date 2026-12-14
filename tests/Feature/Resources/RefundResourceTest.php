<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Enums\RefundStatus;
use LegionHQ\LaravelPayrex\Exceptions\InvalidStateException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;

it('creates a refund', function () {
    Http::fake(['https://api.payrexhq.com/refunds' => Http::response(loadFixture('refund/created.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->refunds()->create(
        paymentId: 'pay_xxxxx',
        amount: 10000,
        currency: 'PHP',
        reason: 'others',
        remarks: 'The customer is disappointed about item XYZ.',
    );

    expect($result)->toBeInstanceOf(Refund::class)
        ->and($result->id)->toBe('re_xxxxx')
        ->and($result->resource)->toBe('refund')
        ->and($result->amount)->toBe(10000)
        ->and($result->currency)->toBe('PHP')
        ->and($result->status)->toBe(RefundStatus::Succeeded)
        ->and($result->paymentId)->toBe('pay_xxxxx')
        ->and($result->reason)->toBe(RefundReason::Others)
        ->and($result->description)->toBe('')
        ->and($result->remarks)->toBe('The customer is disappointed about item XYZ.')
        ->and($result->metadata)->toBe([])
        ->and($result->livemode)->toBeFalse();

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/refunds'
            && $r->method() === 'POST'
            && $r['payment_id'] === 'pay_xxxxx'
            && $r['amount'] === '10000'
            && $r['currency'] === 'PHP'
            && $r['reason'] === 'others';
    });
});

it('updates a refund', function () {
    Http::fake(['https://api.payrexhq.com/refunds/re_xxxxx' => Http::response(loadFixture('refund/updated.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->refunds()->update(
        're_xxxxx',
        metadata: ['ticket_id' => 'SUP-001', 'resolved' => 'true'],
    );

    expect($result)->toBeInstanceOf(Refund::class)
        ->and($result->id)->toBe('re_xxxxx')
        ->and($result->metadata)->toBe(['ticket_id' => 'SUP-001', 'resolved' => 'true']);

    Http::assertSent(function ($r) {
        return $r->url() === 'https://api.payrexhq.com/refunds/re_xxxxx'
            && $r->method() === 'PUT'
            && $r['metadata'] === ['ticket_id' => 'SUP-001', 'resolved' => 'true'];
    });
});

it('refunds remaining balance on partially refunded and QR Ph payments via full() and guards zero-balance payments', function () {
    Payrex::fake([
        'GET payments/pay_partial' => [
            'id' => 'pay_partial',
            'amount' => 10000,
            'amount_refunded' => 3500,
            'refunded' => true,
            'status' => 'paid',
            'currency' => 'PHP',
            'payment_method' => ['type' => 'card'],
        ],
        'GET payments/pay_qrph' => [
            'id' => 'pay_qrph',
            'amount' => 10000,
            'amount_refunded' => 0,
            'refunded' => false,
            'status' => 'paid',
            'currency' => 'PHP',
            'payment_method' => ['type' => 'qrph'],
        ],
        'GET payments/pay_already_refunded' => [
            'id' => 'pay_already_refunded',
            'amount' => 50000,
            'amount_refunded' => 50000,
            'status' => 'paid',
            'refunded' => true,
            'payment_method' => ['type' => 'card'],
        ],
    ]);

    $refund = Payrex::refunds()->full('pay_partial', remarks: 'Full balance');
    expect($refund->amount)->toBe(6500);

    $qrphRefund = Payrex::refunds()->full('pay_qrph');
    expect($qrphRefund->amount)->toBe(10000);

    Payrex::assertSent('POST refunds', [
        'payment_id' => 'pay_partial',
        'amount' => 6500,
        'reason' => RefundReason::RequestedByCustomer->value,
        'remarks' => 'Full balance',
    ]);
    Payrex::assertSent('POST refunds', ['payment_id' => 'pay_qrph', 'amount' => 10000]);

    expect(fn () => Payrex::refunds()->full('pay_already_refunded'))
        ->toThrow(InvalidStateException::class);
});
