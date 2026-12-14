<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\Payment;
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

it('refunds what is left of a payment with full()', function (int $amount, int $amountRefunded, int $refundedNow) {
    Payrex::fake(['GET payments/pay_1' => ['status' => 'paid', 'amount' => $amount, 'amount_refunded' => $amountRefunded]]);

    $refund = Payrex::refunds()->full('pay_1', RefundReason::RequestedByCustomer, remarks: 'Full balance');

    expect($refund->amount)->toBe($refundedNow);
    Payrex::assertSent('POST refunds', [
        'payment_id' => 'pay_1',
        'amount' => $refundedNow,
        'reason' => 'requested_by_customer',
        'remarks' => 'Full balance',
    ]);
})->with([
    'nothing refunded yet' => [10000, 0, 10000],
    'partly refunded' => [10000, 3500, 6500],
    'one centavo left' => [10000, 9999, 1],
]);

it('takes the payment under the same name in create() and full()', function () {
    Payrex::fake(['GET payments/pay_1' => ['status' => 'paid', 'amount' => 10000, 'amount_refunded' => 0]]);

    Payrex::refunds()->create(paymentId: 'pay_1', amount: 5000, reason: RefundReason::Others);
    Payrex::refunds()->full(paymentId: 'pay_1', reason: RefundReason::Others);

    Payrex::assertSentTimes('POST refunds', 2, ['payment_id' => 'pay_1']);
});

it('says why full() cannot refund a payment', function (array $attributes, string $message) {
    Payrex::fake(['GET payments/pay_1' => ['amount' => 5000, ...$attributes]]);

    expect(fn () => Payrex::refunds()->full('pay_1', RefundReason::Others))->toThrow(InvalidStateException::class, $message);
    Payrex::assertNotSent('POST refunds');
})->with([
    'failed payment' => [['status' => 'failed'], 'Payment [pay_1] has nothing left to refund. Its status is "failed".'],
    'nothing left' => [['status' => 'paid', 'amount_refunded' => 5000], 'Payment [pay_1] has nothing left to refund. Its status is "paid".'],
]);

it('sends the currency given to create()', function () {
    Payrex::fake();

    Payrex::refunds()->create('pay_1', 5000, RefundReason::Others, currency: 'USD');

    Payrex::assertSent('POST refunds', ['currency' => 'USD']);
});

it('refunds what PayRex says is left when full() is given a payment that is out of date', function () {
    Payrex::fake(['GET payments/pay_1' => ['status' => 'paid', 'amount' => 5000, 'amount_refunded' => 2000, 'currency' => 'USD']]);

    $payment = Payment::from(['id' => 'pay_1', 'status' => 'paid', 'amount' => 5000, 'currency' => 'USD']);

    Payrex::refunds()->full($payment, RefundReason::Fraudulent);

    Payrex::assertSent('POST refunds', ['amount' => 3000, 'reason' => 'fraudulent', 'currency' => 'USD']);
});
