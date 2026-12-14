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
use LegionHQ\LaravelPayrex\Data\CheckoutSessionLineItem;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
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
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;
use LegionHQ\LaravelPayrex\Enums\PayoutStatus;
use LegionHQ\LaravelPayrex\Enums\PayoutTransactionType;
use LegionHQ\LaravelPayrex\Enums\RefundStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

it('turns a data object into JSON', function () {
    $customer = Customer::from(['id' => 'cus_1', 'livemode' => false]);

    expect($customer)->toBeInstanceOf(Jsonable::class)
        ->and(json_decode($customer->toJson(), true))->toBe(['id' => 'cus_1', 'livemode' => false]);
});

it('reads the mode of a resource from livemode', function (?bool $livemode, bool $isLiveMode, bool $isTestMode) {
    $customer = Customer::from(['id' => 'cus_1', 'livemode' => $livemode]);

    expect($customer->isLiveMode())->toBe($isLiveMode)
        ->and($customer->isTestMode())->toBe($isTestMode);
})->with([
    'live' => [true, true, false],
    'test' => [false, false, true],
    'unknown' => [null, false, false],
]);

it('gives a metadata value, or the default for a missing key', function () {
    $customer = Customer::from(['id' => 'cus_1', 'metadata' => ['tier' => 'gold']]);

    expect($customer->metadata('tier'))->toBe('gold')
        ->and($customer->metadata('missing', 'default'))->toBe('default');
});

it('keeps the secrets of its items out of a collection as an array or JSON', function () {
    $collection = new PayrexCollection([
        'resource' => 'list',
        'has_more' => false,
        'data' => [loadFixture('webhook/created.json')],
    ], WebhookEndpoint::class);

    expect($collection)->toBeInstanceOf(Arrayable::class)
        ->and($collection)->toBeInstanceOf(Jsonable::class)
        ->and($collection->toArray()['data'][0])->not->toHaveKey('secret_key')
        ->and($collection->toJson())->not->toContain('whsk_xxxxx');
});

it('reads a nested field of a raw response by its dot path', function () {
    $response = RawResponse::from(['nested' => ['value' => 42]]);

    expect($response->get('nested.value'))->toBe(42)
        ->and($response->get('nested.missing', 'fallback'))->toBe('fallback');
});

it('hydrates the card a payment was made with', function () {
    $card = Payment::from(loadFixture('payment/paid.json'))->paymentMethod?->card;

    expect($card)->toBeInstanceOf(CardDetails::class)
        ->and($card?->brand)->toBe('visa')
        ->and($card?->first6)->toBe('424242')
        ->and($card?->last4)->toBe('4242')
        ->and($card?->approvalCode)->toBe('test');
});

it('hydrates the consolidated amount and status of a payment', function () {
    $payment = Payment::from(loadFixture('payment/paid.json'));

    expect($payment->consolidatedNetAmount)->toBe(149900)
        ->and($payment->consolidatedStatus)->toBe('paid');
});

it('tells a paid payment from a failed one', function (string $status, bool $isPaid, bool $isFailed) {
    $payment = Payment::from(['id' => 'pay_1', 'status' => $status]);

    expect($payment->isPaid())->toBe($isPaid)
        ->and($payment->isFailed())->toBe($isFailed);
})->with([
    'paid' => ['paid', true, false],
    'failed' => ['failed', false, true],
]);

it('says how much of a payment was refunded', function (int $refunded, bool $isRefunded, bool $isPartly, bool $isFully, int $refundable) {
    $payment = Payment::from(['id' => 'pay_1', 'amount' => 10000, 'amount_refunded' => $refunded, 'refunded' => $refunded > 0, 'status' => 'paid']);

    expect($payment->isRefunded())->toBe($isRefunded)
        ->and($payment->isPartiallyRefunded())->toBe($isPartly)
        ->and($payment->isFullyRefunded())->toBe($isFully)
        ->and($payment->refundableAmount())->toBe($refundable);
})->with([
    'nothing' => [0, false, false, false, 10000],
    'part of it' => [3000, true, true, false, 7000],
    'all of it' => [10000, true, false, true, 0],
]);

it('gives the card of a saved card', function () {
    $paymentMethod = PaymentMethod::from([
        'id' => 'pm_card',
        'type' => 'card',
        'details' => ['brand' => 'mastercard', 'first6' => '555555', 'last4' => '5555', 'approval_code' => 'ABC123'],
    ]);

    expect($paymentMethod->card())->toBeInstanceOf(CardDetails::class)
        ->and($paymentMethod->card()?->first6)->toBe('555555')
        ->and($paymentMethod->card()?->approvalCode)->toBe('ABC123')
        ->and($paymentMethod->card()?->last4)->toBe('5555')
        ->and($paymentMethod->card()?->brand)->toBe('mastercard')
        ->and($paymentMethod->phone())->toBeNull();
});

it('gives the phone number of a saved wallet', function () {
    $paymentMethod = PaymentMethod::from([
        'id' => 'pm_gcash',
        'type' => 'gcash',
        'details' => ['phone' => '09171234567'],
    ]);

    expect($paymentMethod->phone())->toBe('09171234567')
        ->and($paymentMethod->card())->toBeNull();
});

it('hydrates the BDO installment options, including a type this package does not know', function () {
    $options = PaymentMethodOptions::from([
        'bdo_installment' => [
            'installment_types' => ['regular', 'zero', 'future_type'],
            'payment_terms' => [3, 6, 12],
        ],
    ]);

    expect($options->bdoInstallment)->toBeInstanceOf(BdoInstallmentOptions::class)
        ->and($options->bdoInstallment?->installmentTypes)->toBe(['regular', 'zero', 'future_type'])
        ->and($options->bdoInstallment?->paymentTerms)->toBe([3, 6, 12]);
});

it('hydrates the customer of a customer session', function () {
    $session = CustomerSession::from([
        'id' => 'cus_s_1',
        'customer_id' => 'cus_1',
        'customer' => ['id' => 'cus_1', 'name' => 'Juan'],
    ]);

    expect($session->customer)->toBeInstanceOf(Customer::class)
        ->and($session->customer?->name)->toBe('Juan');
});

it('takes a customer session as expired once its time has passed, whatever PayRex said', function () {
    $session = CustomerSession::from([
        'id' => 'cus_s_1',
        'expired' => false,
        'expired_at' => CarbonImmutable::now()->subMinute()->getTimestamp(),
    ]);

    expect($session->isExpired())->toBeTrue();
});

it('gives the payment methods and events it knows as enum cases', function (DataObject $object, string $method, array $cases) {
    expect($object->{$method}())->toBe($cases);
})->with([
    'payment intent' => [fn () => PaymentIntent::from(['id' => 'pi_1', 'payment_methods' => ['card', 'gcash', 'unknown']]), 'paymentMethodTypes', [PaymentMethodType::Card, PaymentMethodType::GCash]],
    'checkout session' => [fn () => CheckoutSession::from(['id' => 'cs_1', 'payment_methods' => ['maya']]), 'paymentMethodTypes', [PaymentMethodType::Maya]],
    'setup intent' => [fn () => SetupIntent::from(['id' => 'si_1', 'payment_methods' => ['gcash']]), 'paymentMethodTypes', [PaymentMethodType::GCash]],
    'payment settings' => [fn () => PaymentSettings::from(['payment_methods' => ['qrph']]), 'paymentMethodTypes', [PaymentMethodType::QrPh]],
    'webhook endpoint' => [fn () => WebhookEndpoint::from(['id' => 'wh_1', 'events' => ['payment_intent.succeeded', 'future.event']]), 'eventTypes', [WebhookEventType::PaymentIntentSucceeded]],
]);

it('redirects to the page of a billing statement', function () {
    $redirect = BillingStatement::from(['id' => 'bstm_1', 'billing_statement_url' => 'https://bill.payrexhq.com/b/test'])->redirect();

    expect($redirect)->toBeInstanceOf(PayrexRedirect::class)
        ->and($redirect->url)->toBe('https://bill.payrexhq.com/b/test');
});

it('refuses to redirect to a draft billing statement, which has no page yet', function () {
    BillingStatement::from(['id' => 'bstm_draft', 'status' => 'draft'])->redirect();
})->throws(LogicException::class, 'Billing statement [bstm_draft] has no URL to redirect to.');

it('has failed when the last attempt was refused and no payment followed', function (array $attributes, bool $hasFailed) {
    expect(PaymentIntent::from(['id' => 'pi_1', ...$attributes])->hasFailed())->toBe($hasFailed);
})->with([
    'declined' => [['status' => 'awaiting_payment_method', 'last_payment_error' => ['code' => 'card_declined', 'detail' => 'The card was declined.']], true],
    'paid after a decline' => [['status' => 'succeeded', 'last_payment_error' => ['code' => 'card_declined', 'detail' => 'The card was declined.']], false],
    'no attempt yet' => [['status' => 'awaiting_payment_method'], false],
]);

it('reads the page of a billing statement from the url field of the PayRex docs too', function () {
    $statement = BillingStatement::from(['id' => 'bstm_1', 'url' => 'https://bill.payrexhq.com/b/doc_link', 'merchant_id' => 'mer_1']);

    expect($statement->billingStatementUrl)->toBe('https://bill.payrexhq.com/b/doc_link')
        ->and($statement->redirect()->url)->toBe('https://bill.payrexhq.com/b/doc_link')
        ->and($statement->merchantId)->toBe('mer_1');
});

it('multiplies the amount of a line item by its quantity', function () {
    expect(CheckoutSessionLineItem::from(['id' => 'cs_li_1', 'amount' => 1500, 'quantity' => 2])->totalAmount())->toBe(3000)
        ->and(BillingStatementLineItem::from(['id' => 'bstm_li_1', 'unit_price' => 2500, 'quantity' => 3])->totalAmount())->toBe(7500);
});

it('reads a deleted resource from a raw response', function () {
    $response = RawResponse::from(['id' => 'cus_1', 'resource' => 'customer', 'deleted' => true]);

    expect($response->toObject())->toBeInstanceOf(DeletedResource::class)
        ->and(DeletedResource::from(['id' => 'cus_1'])->deleted)->toBeFalse();
});

it('reads the capture type of a checkout session', function () {
    expect(CheckoutSession::from(['id' => 'cs_1', 'capture_type' => 'manual'])->captureType)->toBe(CaptureType::Manual);
});

it('skips the members of a raw list that are not a resource', function () {
    $collection = RawResponse::from([
        'data' => [
            'bad',
            ['resource' => 'customer'],
            ['id' => 'unk_1', 'resource' => 'brand_new_resource'],
            ['id' => 'cus_1', 'resource' => 'customer', 'name' => 'Ana'],
        ],
    ])->toCollection();

    expect($collection->count())->toBe(2)
        ->and($collection->last())->toBeInstanceOf(Customer::class);
});

it('answers each status question for every status PayRex sends', function (string $class, string $question, array $yesFor, string $statuses, string $key = 'status') {
    $answeredYes = array_values(array_filter(
        $statuses::cases(),
        fn (BackedEnum $status): bool => $class::from(['id' => 'id_1', $key => $status->value])->{$question}(),
    ));

    expect($answeredYes)->toBe($yesFor)
        ->and($class::from(['id' => 'id_1'])->{$question}())->toBeFalse();
})->with([
    [PaymentIntent::class, 'isAwaitingPaymentMethod', [PaymentIntentStatus::AwaitingPaymentMethod], PaymentIntentStatus::class],
    [PaymentIntent::class, 'requiresAction', [PaymentIntentStatus::AwaitingNextAction], PaymentIntentStatus::class],
    [PaymentIntent::class, 'isAwaitingCapture', [PaymentIntentStatus::AwaitingCapture], PaymentIntentStatus::class],
    [PaymentIntent::class, 'isProcessing', [PaymentIntentStatus::Processing], PaymentIntentStatus::class],
    [PaymentIntent::class, 'isSucceeded', [PaymentIntentStatus::Succeeded], PaymentIntentStatus::class],
    [PaymentIntent::class, 'isCanceled', [PaymentIntentStatus::Canceled], PaymentIntentStatus::class],
    [PaymentIntent::class, 'canBeCanceled', [PaymentIntentStatus::AwaitingPaymentMethod, PaymentIntentStatus::AwaitingCapture], PaymentIntentStatus::class],
    [SetupIntent::class, 'isAwaitingPaymentMethod', [SetupIntentStatus::AwaitingPaymentMethod], SetupIntentStatus::class],
    [SetupIntent::class, 'canBeCanceled', [SetupIntentStatus::AwaitingPaymentMethod], SetupIntentStatus::class],
    [SetupIntent::class, 'requiresAction', [SetupIntentStatus::AwaitingAction, SetupIntentStatus::AwaitingNextAction], SetupIntentStatus::class],
    [SetupIntent::class, 'isProcessing', [SetupIntentStatus::Processing], SetupIntentStatus::class],
    [SetupIntent::class, 'isSucceeded', [SetupIntentStatus::Succeeded], SetupIntentStatus::class],
    [SetupIntent::class, 'isCanceled', [SetupIntentStatus::Canceled], SetupIntentStatus::class],
    [Payment::class, 'isPaid', [PaymentStatus::Paid], PaymentStatus::class],
    [Payment::class, 'isFailed', [PaymentStatus::Failed], PaymentStatus::class],
    [Refund::class, 'isSucceeded', [RefundStatus::Succeeded], RefundStatus::class],
    [Refund::class, 'isFailed', [RefundStatus::Failed], RefundStatus::class],
    [Refund::class, 'isPending', [RefundStatus::Pending], RefundStatus::class],
    [CheckoutSession::class, 'isActive', [CheckoutSessionStatus::Active], CheckoutSessionStatus::class],
    [CheckoutSession::class, 'isCompleted', [CheckoutSessionStatus::Completed], CheckoutSessionStatus::class],
    [CheckoutSession::class, 'isExpired', [CheckoutSessionStatus::Expired], CheckoutSessionStatus::class],
    [BillingStatement::class, 'isDraft', [BillingStatementStatus::Draft], BillingStatementStatus::class],
    [BillingStatement::class, 'isOpen', [BillingStatementStatus::Open], BillingStatementStatus::class],
    [BillingStatement::class, 'isPaid', [BillingStatementStatus::Paid], BillingStatementStatus::class],
    [BillingStatement::class, 'isVoid', [BillingStatementStatus::Void], BillingStatementStatus::class],
    [BillingStatement::class, 'isUncollectible', [BillingStatementStatus::Uncollectible], BillingStatementStatus::class],
    [BillingStatement::class, 'canBeVoided', [BillingStatementStatus::Open, BillingStatementStatus::Uncollectible], BillingStatementStatus::class],
    [BillingStatement::class, 'canBeMarkedUncollectible', [BillingStatementStatus::Open, BillingStatementStatus::Void], BillingStatementStatus::class],
    [Payout::class, 'isPending', [PayoutStatus::Pending], PayoutStatus::class],
    [Payout::class, 'isInTransit', [PayoutStatus::InTransit], PayoutStatus::class],
    [Payout::class, 'isFailed', [PayoutStatus::Failed], PayoutStatus::class],
    [Payout::class, 'isSuccessful', [PayoutStatus::Successful], PayoutStatus::class],
    [PayoutTransaction::class, 'isPayment', [PayoutTransactionType::Payment], PayoutTransactionType::class, 'transaction_type'],
    [PayoutTransaction::class, 'isRefund', [PayoutTransactionType::Refund], PayoutTransactionType::class, 'transaction_type'],
    [PayoutTransaction::class, 'isAdjustment', [PayoutTransactionType::Adjustment], PayoutTransactionType::class, 'transaction_type'],
    [WebhookEndpoint::class, 'isEnabled', [WebhookEndpointStatus::Enabled], WebhookEndpointStatus::class],
    [WebhookEndpoint::class, 'isDisabled', [WebhookEndpointStatus::Disabled], WebhookEndpointStatus::class],
    [PaymentMethod::class, 'isCard', [PaymentMethodType::Card], PaymentMethodType::class, 'type'],
]);

it('has no line item total without a quantity', function () {
    expect(CheckoutSessionLineItem::from(['id' => 'cs_li_1', 'amount' => 1000])->totalAmount())->toBeNull()
        ->and(BillingStatementLineItem::from(['id' => 'bstm_li_1', 'unit_price' => 1000])->totalAmount())->toBeNull();
});

it('takes the checkout total from the session, then from its payment intent', function (array $attributes, ?int $total) {
    expect(CheckoutSession::from(['id' => 'cs_1', ...$attributes])->totalAmount())->toBe($total);
})->with([
    'session' => [['amount' => 100, 'payment_intent' => ['id' => 'pi_1', 'amount' => 200]], 100],
    'payment intent' => [['payment_intent' => ['id' => 'pi_1', 'amount' => 200]], 200],
    'neither' => [[], null],
]);

it('can capture a payment intent only while it holds an amount', function (array $attributes, bool $canBeCaptured) {
    $this->travelTo('2026-06-01 12:00:00');

    expect(PaymentIntent::from(['id' => 'pi_1', ...$attributes])->canBeCaptured())->toBe($canBeCaptured);
})->with([
    'held, without a deadline' => [['status' => 'awaiting_capture', 'amount_capturable' => 1], true],
    'nothing held' => [['status' => 'awaiting_capture', 'amount_capturable' => 0], false],
    'amount unknown' => [['status' => 'awaiting_capture'], false],
    'already captured' => [['status' => 'succeeded', 'amount_capturable' => 10000], false],
    'held until later' => [['status' => 'awaiting_capture', 'amount_capturable' => 1, 'capture_before_at' => 1780322400], true],
    'deadline passed' => [['status' => 'awaiting_capture', 'amount_capturable' => 1, 'capture_before_at' => 1780304400], false],
]);

it('expires a customer session by its flag or its time', function (array $attributes, bool $expired) {
    $this->travelTo('2026-06-01 12:00:00');

    expect(CustomerSession::from(['id' => 'cus_s_1', ...$attributes])->isExpired())->toBe($expired);
})->with([
    'flag set before its time' => [['expired' => true, 'expired_at' => 1780322400], true],
    'time still ahead' => [['expired' => false, 'expired_at' => 1780322400], false],
    'time passed' => [['expired' => false, 'expired_at' => 1780304400], true],
    'neither known' => [[], false],
]);

it('reads where a setup intent sends the customer next', function () {
    $setupIntent = SetupIntent::from(['id' => 'si_1', 'next_action' => ['type' => 'redirect', 'redirect_url' => 'https://payrex.test/3ds']]);

    expect($setupIntent->nextAction?->redirectUrl)->toBe('https://payrex.test/3ds')
        ->and(SetupIntent::from(['id' => 'si_1'])->nextAction)->toBeNull();
});

it('says which keys a raw response has', function () {
    $response = RawResponse::from(['nested' => ['value' => null]]);

    expect($response->has('nested.value'))->toBeTrue()
        ->and($response->has('nested.other'))->toBeFalse();
});

it('reads the refund state of a payment from its amounts', function (array $attributes, bool $refunded, bool $fully, bool $partially, int $refundable) {
    $payment = Payment::from(['id' => 'pay_1', 'status' => 'paid', ...$attributes]);

    expect($payment->isRefunded())->toBe($refunded)
        ->and($payment->isFullyRefunded())->toBe($fully)
        ->and($payment->isPartiallyRefunded())->toBe($partially)
        ->and($payment->refundableAmount())->toBe($refundable);
})->with([
    'nothing refunded' => [['amount' => 100, 'amount_refunded' => 0, 'refunded' => false], false, false, false, 100],
    'one centavo refunded' => [['amount' => 100, 'amount_refunded' => 1, 'refunded' => false], true, false, true, 99],
    'one centavo left' => [['amount' => 100, 'amount_refunded' => 99, 'refunded' => false], true, false, true, 1],
    'all refunded' => [['amount' => 100, 'amount_refunded' => 100, 'refunded' => false], true, true, false, 0],
    'flag alone, which PayRex sets for a partial refund too' => [['amount' => 100, 'refunded' => true], true, false, false, 0],
    'refunded amount unknown' => [['amount' => 100, 'refunded' => false], false, false, false, 100],
    'amount unknown' => [['amount_refunded' => 1, 'refunded' => true], true, false, true, 0],
    'zero amount' => [['amount' => 0, 'amount_refunded' => 0, 'refunded' => false], false, false, false, 0],
    'a failed payment' => [['status' => 'failed', 'amount' => 100, 'amount_refunded' => 0, 'refunded' => false], false, false, false, 0],
]);

it('calls a billing statement overdue only while it is open and past its due date', function (string $status, int $daysUntilDue, bool $overdue) {
    $statement = BillingStatement::from(['id' => 'bstm_1', 'status' => $status, 'due_at' => CarbonImmutable::now()->addDays($daysUntilDue)->getTimestamp()]);

    expect($statement->isOverdue())->toBe($overdue);
})->with([
    'open, past due' => ['open', -1, true],
    'open, not due yet' => ['open', 1, false],
    'paid, past due' => ['paid', -1, false],
]);

it('refuses to redirect to a blank URL', function (string $class, string $attribute) {
    expect(fn () => $class::from(['id' => 'id_1', $attribute => ' '])->redirect())->toThrow(LogicException::class, 'has no URL to redirect to.');
})->with([
    [CheckoutSession::class, 'url'],
    [BillingStatement::class, 'billing_statement_url'],
]);

it('answers null for the details of a payment method that is missing', function () {
    $payment = Payment::from(['id' => 'pay_1']);

    expect($payment->paymentMethodType())->toBeNull()
        ->and($payment->card())->toBeNull()
        ->and($payment->qrph())->toBeNull()
        ->and(Payment::from(loadFixture('payment/paid.json'))->card()?->last4)->toBe('4242');
});
