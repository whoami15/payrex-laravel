<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Contracts\Support\Jsonable;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\CardDetails;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PageSessionLineItem;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\RawResponse;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

it('provides Jsonable, Dumpable, mode predicates, and metadata lookup on DTOs', function () {
    $customer = Customer::from([
        'id' => 'cus_1',
        'livemode' => false,
        'metadata' => ['tier' => 'gold'],
    ]);

    expect($customer)->toBeInstanceOf(Jsonable::class)
        ->and($customer->isTest())->toBeTrue()
        ->and($customer->isLive())->toBeFalse()
        ->and($customer->metadata('tier'))->toBe('gold')
        ->and($customer->metadata('missing', 'default'))->toBe('default')
        ->and(json_decode($customer->toJson(), true))->toMatchArray(['id' => 'cus_1', 'livemode' => false]);

    $live = Customer::from(['id' => 'cus_2', 'livemode' => true]);
    expect($live->isLive())->toBeTrue()->and($live->isTest())->toBeFalse();
});

it('implements Arrayable and Jsonable on PayrexCollection and dot-get on RawResponse', function () {
    $collection = new PayrexCollection([
        'resource' => 'list',
        'has_more' => false,
        'data' => [loadFixture('webhook/created.json')],
    ], WebhookEndpoint::class);

    expect($collection)->toBeInstanceOf(Arrayable::class)
        ->and($collection)->toBeInstanceOf(Jsonable::class)
        ->and($collection->toArray()['data'][0])->not->toHaveKey('secret_key')
        ->and($collection->toJson())->not->toContain('whsk_xxxxx');

    $raw = RawResponse::from(['nested' => ['value' => 42]]);
    expect($raw->get('nested.value'))->toBe(42)
        ->and($raw->get('nested.missing', 'fallback'))->toBe('fallback');
});

it('hydrates CardDetails on PaymentMethodDetails and provides helpers on PaymentMethod', function () {
    $payment = Payment::from(loadFixture('payment/paid.json'));

    expect($payment->paymentMethod?->card)->toBeInstanceOf(CardDetails::class)
        ->and($payment->paymentMethod?->card?->brand)->toBe('visa')
        ->and($payment->paymentMethod?->card?->first6)->toBe('424242')
        ->and($payment->paymentMethod?->card?->last4)->toBe('4242')
        ->and($payment->paymentMethod?->card?->approvalCode)->toBe('test')
        ->and($payment->consolidatedNetAmount)->toBe(149900)
        ->and($payment->consolidatedStatus)->toBe('paid')
        ->and($payment->isPaid())->toBeTrue()
        ->and($payment->isFailed())->toBeFalse()
        ->and($payment->isRefunded())->toBeFalse()
        ->and($payment->isPartiallyRefunded())->toBeFalse()
        ->and($payment->refundableAmount())->toBe(149900);

    $partial = Payment::from(['id' => 'pay_2', 'amount' => 10000, 'amount_refunded' => 3000, 'refunded' => true, 'status' => 'paid']);
    expect($partial->isPartiallyRefunded())->toBeTrue()
        ->and($partial->isRefunded())->toBeTrue()
        ->and($partial->isFullyRefunded())->toBeFalse()
        ->and($partial->refundableAmount())->toBe(7000);

    $full = Payment::from(['id' => 'pay_3', 'amount' => 10000, 'amount_refunded' => 10000, 'refunded' => true, 'status' => 'paid']);
    expect($full->isRefunded())->toBeTrue()
        ->and($full->isFullyRefunded())->toBeTrue()
        ->and($full->isPartiallyRefunded())->toBeFalse()
        ->and($full->refundableAmount())->toBe(0);

    $cardPm = PaymentMethod::from([
        'id' => 'pm_card',
        'type' => 'card',
        'details' => ['brand' => 'mastercard', 'first6' => '555555', 'last4' => '5555', 'approval_code' => 'ABC123'],
    ]);
    expect($cardPm->card())->toBeInstanceOf(CardDetails::class)
        ->and($cardPm->card()?->first6)->toBe('555555')
        ->and($cardPm->card()?->approvalCode)->toBe('ABC123')
        ->and($cardPm->last4())->toBe('5555')
        ->and($cardPm->brand())->toBe('mastercard')
        ->and($cardPm->phone())->toBeNull();

    $gcashPm = PaymentMethod::from([
        'id' => 'pm_gcash',
        'type' => 'gcash',
        'details' => ['phone' => '09171234567'],
    ]);
    expect($gcashPm->card())->toBeNull()
        ->and($gcashPm->phone())->toBe('09171234567');
});

it('hydrates BdoInstallmentOptions on PaymentMethodOptions and Customer on CustomerSession', function () {
    $options = PaymentMethodOptions::from([
        'bdo_installment' => [
            'installment_types' => ['regular', 'zero', 'future_type'],
            'payment_terms' => [3, 6, 12],
        ],
    ]);

    expect($options->bdoInstallment)->toBeInstanceOf(BdoInstallmentOptions::class)
        ->and($options->bdoInstallment?->installmentTypes)->toBe(['regular', 'zero', 'future_type'])
        ->and($options->bdoInstallment?->installmentTypes())->toBe([InstallmentType::Regular, InstallmentType::Zero])
        ->and($options->bdoInstallment?->paymentTerms)->toBe([3, 6, 12]);

    $session = CustomerSession::from([
        'id' => 'cus_s_1',
        'customer_id' => 'cus_1',
        'customer' => ['id' => 'cus_1', 'name' => 'Juan'],
        'expired' => false,
        'expired_at' => CarbonImmutable::now()->subMinute()->getTimestamp(),
    ]);

    expect($session->customer)->toBeInstanceOf(Customer::class)
        ->and($session->customer?->name)->toBe('Juan')
        ->and($session->isExpired())->toBeTrue();
});

it('provides status predicates, enum helpers, and BillingStatement::redirect()', function () {
    $intent = PaymentIntent::from([
        'id' => 'pi_1',
        'status' => 'awaiting_next_action',
        'payment_methods' => ['card', 'gcash', 'unknown'],
        'next_action' => ['type' => 'redirect', 'redirect_url' => 'https://payrex.test/3ds'],
    ]);

    expect($intent->requiresAction())->toBeTrue()
        ->and($intent->nextActionUrl())->toBe('https://payrex.test/3ds')
        ->and($intent->isSucceeded())->toBeFalse()
        ->and($intent->paymentMethodTypes())->toBe([PaymentMethodType::Card, PaymentMethodType::GCash]);

    $checkout = CheckoutSession::from(['id' => 'cs_1', 'status' => 'active', 'payment_methods' => ['maya']]);
    expect($checkout->isActive())->toBeTrue()
        ->and($checkout->isCompleted())->toBeFalse()
        ->and($checkout->isExpired())->toBeFalse()
        ->and($checkout->paymentMethodTypes())->toBe([PaymentMethodType::Maya]);

    $statement = BillingStatement::from([
        'id' => 'bstm_1',
        'status' => 'open',
        'billing_statement_url' => 'https://bill.payrexhq.com/b/test',
        'due_at' => CarbonImmutable::now()->subDay()->getTimestamp(),
    ]);

    expect($statement->isOpen())->toBeTrue()
        ->and($statement->isOverdue())->toBeTrue()
        ->and($statement->redirect())->toBeInstanceOf(PayrexRedirect::class)
        ->and($statement->redirect()->url)->toBe('https://bill.payrexhq.com/b/test');

    expect(fn () => BillingStatement::from(['id' => 'bstm_draft', 'status' => 'draft'])->redirect())
        ->toThrow(LogicException::class, 'Billing statement [bstm_draft] has no URL to redirect to.');

    $refund = Refund::from(['id' => 're_1', 'status' => 'pending']);
    expect($refund->isPending())->toBeTrue()->and($refund->isSucceeded())->toBeFalse()->and($refund->isFailed())->toBeFalse();

    $setup = SetupIntent::from(['id' => 'si_1', 'status' => 'awaiting_action', 'payment_methods' => ['gcash']]);
    expect($setup->requiresAction())->toBeTrue()
        ->and($setup->paymentMethodTypes())->toBe([PaymentMethodType::GCash]);

    $webhook = WebhookEndpoint::from(['id' => 'wh_1', 'status' => 'enabled', 'events' => ['payment_intent.succeeded', 'future.event']]);
    expect($webhook->isEnabled())->toBeTrue()
        ->and($webhook->isDisabled())->toBeFalse()
        ->and($webhook->eventTypes())->toBe([WebhookEventType::PaymentIntentSucceeded]);

    $payout = Payout::from(['id' => 'po_1', 'status' => 'successful']);
    expect($payout->isSuccessful())->toBeTrue()->and($payout->isInTransit())->toBeFalse();

    $settings = PaymentSettings::from(['payment_methods' => ['qrph']]);
    expect($settings->paymentMethodTypes())->toBe([PaymentMethodType::QrPh]);
});

it('handles PayRex partial refunds, isRefundable() parity, BillingStatement url fallback, and domain predicates', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 12:00:00', 'UTC'));

    $qrphPayment = Payment::from([
        'id' => 'pay_qrph',
        'amount' => 20000,
        'amount_refunded' => 0,
        'status' => 'paid',
        'refunded' => false,
        'payment_method' => ['type' => 'qrph'],
    ]);
    $failedPayment = Payment::from(['id' => 'pay_fail', 'status' => 'failed', 'amount' => 10000, 'amount_refunded' => 0]);
    $partial = Payment::from(['id' => 'pay_part', 'status' => 'paid', 'amount' => 10000, 'amount_refunded' => 4000, 'refunded' => true]);
    $unknownBalanceRefunded = Payment::from(['id' => 'pay_unk', 'status' => 'paid', 'amount' => 10000, 'refunded' => true]);

    expect($qrphPayment->isRefundable())->toBeTrue()
        ->and($failedPayment->refundableAmount())->toBe(0)
        ->and($failedPayment->isRefundable())->toBeFalse()
        ->and($partial->isPartiallyRefunded())->toBeTrue()
        ->and($partial->isFullyRefunded())->toBeFalse()
        ->and($partial->isRefundable())->toBeTrue()
        ->and($partial->formattedAmountRefunded())->toBe('₱40.00')
        ->and($unknownBalanceRefunded->isFullyRefunded())->toBeTrue()
        ->and($unknownBalanceRefunded->refundableAmount())->toBe(0);

    $capturable = PaymentIntent::from([
        'id' => 'pi_1',
        'status' => 'awaiting_capture',
        'amount_capturable' => 10000,
        'capture_before_at' => CarbonImmutable::now()->addDays(2)->getTimestamp(),
        'payment_method_options' => ['card' => ['capture_type' => 'manual']],
    ]);
    $expiredHold = PaymentIntent::from([
        'id' => 'pi_2',
        'status' => 'awaiting_capture',
        'amount_capturable' => 10000,
        'capture_before_at' => CarbonImmutable::now()->subMinute()->getTimestamp(),
        'last_payment_error' => ['code' => 'expired', 'detail' => 'Hold expired'],
    ]);

    expect($capturable->isManualCapture())->toBeTrue()
        ->and($capturable->canBeCaptured())->toBeTrue()
        ->and($capturable->canBeCanceled())->toBeTrue()
        ->and($capturable->hasFailed())->toBeFalse()
        ->and($expiredHold->canBeCaptured())->toBeFalse()
        ->and($expiredHold->hasFailed())->toBeTrue()
        ->and(PaymentIntent::from(['id' => 'pi_3', 'status' => 'awaiting_payment_method'])->isAwaitingPaymentMethod())->toBeTrue();

    $fromDocUrl = BillingStatement::from(['id' => 'bstm_doc', 'status' => 'open', 'url' => 'https://bill.payrexhq.com/b/doc_link', 'merchant_id' => 'mer_1']);
    $draft = BillingStatement::from(['id' => 'bstm_1', 'status' => 'draft']);
    $void = BillingStatement::from(['id' => 'bstm_3', 'status' => 'void']);
    $uncollectible = BillingStatement::from(['id' => 'bstm_4', 'status' => 'uncollectible']);

    expect($fromDocUrl->billingStatementUrl)->toBe('https://bill.payrexhq.com/b/doc_link')
        ->and($fromDocUrl->merchantId)->toBe('mer_1')
        ->and($fromDocUrl->redirect()->url)->toBe('https://bill.payrexhq.com/b/doc_link')
        ->and($draft->canBeFinalized())->toBeTrue()
        ->and($draft->canBeVoided())->toBeFalse()
        ->and($fromDocUrl->canBeVoided())->toBeTrue()
        ->and($fromDocUrl->canBeMarkedUncollectible())->toBeTrue()
        ->and($void->canBeVoided())->toBeFalse()
        ->and($void->canBeMarkedUncollectible())->toBeTrue()
        ->and($uncollectible->canBeVoided())->toBeTrue()
        ->and($uncollectible->canBeMarkedUncollectible())->toBeFalse();

    $cs = CheckoutSession::from([
        'id' => 'cs_1',
        'status' => 'active',
        'expires_at' => CarbonImmutable::now()->subSecond()->getTimestamp(),
        'line_items' => [
            ['id' => 'cs_li_1', 'name' => 'A', 'amount' => 1500, 'quantity' => 2],
            ['id' => 'cs_li_2', 'name' => 'B', 'amount' => 500, 'quantity' => 3],
        ],
    ]);
    expect($cs->isPastExpiration())->toBeTrue()
        ->and($cs->totalAmount())->toBe(4500)
        ->and($cs->formattedAmount())->toBe('₱45.00')
        ->and($cs->lineItems[0]->formattedTotalAmount())->toBe('₱30.00');

    expect(BillingStatementLineItem::from(['id' => 'bstm_li_1', 'unit_price' => 2500, 'quantity' => 3])->formattedTotalAmount())->toBe('₱75.00')
        ->and(PaymentMethod::from(['id' => 'pm_1', 'type' => 'gcash'])->label())->toBe('GCash')
        ->and(PaymentMethod::from(['id' => 'pm_1', 'type' => 'gcash'])->isWallet())->toBeTrue()
        ->and(PaymentMethod::from(['id' => 'pm_2', 'type' => 'card'])->isCard())->toBeTrue()
        ->and(DeletedResource::from(['id' => 'cus_1'])->deleted)->toBeFalse()
        ->and(PayoutTransaction::from(['id' => 'po_txn_1', 'transaction_type' => 'refund'])->isRefund())->toBeTrue()
        ->and(RawResponse::from(['id' => 'cus_1', 'resource' => 'customer', 'deleted' => true])->toObject())->toBeInstanceOf(DeletedResource::class)
        ->and(RawResponse::from(['data' => ['bad', ['id' => 'cus_1', 'resource' => 'customer']]])->toCollection()->first())->toBeInstanceOf(Customer::class);

    $endpoint = WebhookEndpoint::from(['id' => 'wh_1', 'resource' => 'webhook', 'secret_key' => 'whsk_secret_123', 'metadata' => ['env' => 'prod']]);
    expect($endpoint->__debugInfo()['secretKey'])->toBe('[REDACTED]')
        ->and($endpoint->__debugInfo()['metadata'])->toBe(['env' => 'prod']);
});

it('supports CheckoutSession::$captureType, SetupIntent::canBeCanceled(), PageSessionLineItem and Payment consolidated formatters, and safe RawResponse::toCollection()', function () {
    $session = CheckoutSession::from(['id' => 'cs_cap', 'capture_type' => 'manual']);
    expect($session->captureType)->toBe(CaptureType::Manual);

    expect(SetupIntent::from(['id' => 'si_1', 'status' => 'awaiting_payment_method'])->canBeCanceled())->toBeTrue()
        ->and(SetupIntent::from(['id' => 'si_2', 'status' => 'awaiting_next_action'])->canBeCanceled())->toBeTrue()
        ->and(SetupIntent::from(['id' => 'si_3', 'status' => 'processing'])->canBeCanceled())->toBeFalse()
        ->and(SetupIntent::from(['id' => 'si_4', 'status' => 'succeeded'])->canBeCanceled())->toBeFalse()
        ->and(SetupIntent::from(['id' => 'si_5', 'status' => 'canceled'])->canBeCanceled())->toBeFalse();

    $pageItem = PageSessionLineItem::from(['id' => 'ps_li_1', 'price_amount' => 12500, 'total_amount' => 25000]);
    expect($pageItem->formattedPriceAmount())->toBe('₱125.00')
        ->and($pageItem->formattedTotalAmount())->toBe('₱250.00');

    $payment = Payment::from(['id' => 'pay_c1', 'currency' => 'PHP', 'consolidated_net_amount' => 98500]);
    expect($payment->formattedConsolidatedNetAmount())->toBe('₱985.00');

    // RawResponse::toCollection() skips ID-less or unknown items when determining resource class
    $collection = RawResponse::from([
        'data' => [
            ['resource' => 'customer'],
            ['id' => 'unk_1', 'resource' => 'brand_new_resource'],
            ['id' => 'cus_1', 'resource' => 'customer', 'name' => 'Ana'],
        ],
    ])->toCollection();
    expect($collection->count())->toBe(2)
        ->and($collection->last())->toBeInstanceOf(Customer::class);
});
