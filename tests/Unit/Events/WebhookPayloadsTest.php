<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\BillingStatementStatus;
use LegionHQ\LaravelPayrex\Enums\CheckoutSessionStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\PaymentStatus;
use LegionHQ\LaravelPayrex\Enums\PayoutStatus;
use LegionHQ\LaravelPayrex\Enums\RefundStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Events\BillingStatementCreated;
use LegionHQ\LaravelPayrex\Events\BillingStatementDeleted;
use LegionHQ\LaravelPayrex\Events\BillingStatementFinalized;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemCreated;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemDeleted;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemUpdated;
use LegionHQ\LaravelPayrex\Events\BillingStatementMarkedUncollectible;
use LegionHQ\LaravelPayrex\Events\BillingStatementOverdue;
use LegionHQ\LaravelPayrex\Events\BillingStatementPaid;
use LegionHQ\LaravelPayrex\Events\BillingStatementSent;
use LegionHQ\LaravelPayrex\Events\BillingStatementUpdated;
use LegionHQ\LaravelPayrex\Events\BillingStatementVoided;
use LegionHQ\LaravelPayrex\Events\BillingStatementWillBeDue;
use LegionHQ\LaravelPayrex\Events\CheckoutSessionExpired;
use LegionHQ\LaravelPayrex\Events\PaymentIntentAmountCapturable;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\PaymentRefunded;
use LegionHQ\LaravelPayrex\Events\PayoutCreated;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\RefundCreated;
use LegionHQ\LaravelPayrex\Events\RefundUpdated;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;

it('reads the webhook PayRex sends for an event', function (
    string $type,
    string $eventClass,
    string $dataClass,
    string $id,
    ?BackedEnum $status = null,
    array $previousAttributes = [],
) {
    $event = PayrexEvent::constructFrom(loadFixture("webhooks/{$type}.json"));

    expect($event)->toBeInstanceOf($eventClass)
        ->and($event->eventType()?->value)->toBe($type)
        ->and($event->id())->toBe('evt_xxxxx')
        ->and($event->isTestMode())->toBeTrue()
        ->and($event->createdAt())->toBeInstanceOf(CarbonImmutable::class)
        ->and($event->previousAttributes())->toBe($previousAttributes)
        ->and($event->data())->toBeInstanceOf($dataClass)
        ->and($event->data()->id)->toBe($id)
        ->and($event->data()->status ?? null)->toBe($status);
})->with([
    ['billing_statement.created', BillingStatementCreated::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Draft],
    ['billing_statement.updated', BillingStatementUpdated::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Draft, ['currency' => 'PHP', 'customer_id' => 'cus_xxxxx', 'description' => 'Test billing statement', 'due_at' => null]],
    ['billing_statement.deleted', BillingStatementDeleted::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Draft],
    ['billing_statement.finalized', BillingStatementFinalized::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Open, ['status' => 'draft']],
    ['billing_statement.sent', BillingStatementSent::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Open],
    ['billing_statement.will_be_due', BillingStatementWillBeDue::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Open],
    ['billing_statement.overdue', BillingStatementOverdue::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Open],
    ['billing_statement.paid', BillingStatementPaid::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Paid, ['status' => 'open']],
    ['billing_statement.voided', BillingStatementVoided::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Void, ['status' => 'open']],
    ['billing_statement.marked_uncollectible', BillingStatementMarkedUncollectible::class, BillingStatement::class, 'bstm_xxxxx', BillingStatementStatus::Uncollectible, ['status' => 'open']],
    ['billing_statement_line_item.created', BillingStatementLineItemCreated::class, BillingStatementLineItem::class, 'bstm_li_xxxxx'],
    ['billing_statement_line_item.updated', BillingStatementLineItemUpdated::class, BillingStatementLineItem::class, 'bstm_li_xxxxx', null, ['quantity' => 1, 'unit_price' => 50000, 'description' => 'Line Item 1']],
    ['billing_statement_line_item.deleted', BillingStatementLineItemDeleted::class, BillingStatementLineItem::class, 'bstm_li_xxxxx'],
    ['checkout_session.expired', CheckoutSessionExpired::class, CheckoutSession::class, 'cs_xxxxx', CheckoutSessionStatus::Expired, ['status' => 'active']],
    ['payment_intent.amount_capturable', PaymentIntentAmountCapturable::class, PaymentIntent::class, 'pi_xxxxx', PaymentIntentStatus::AwaitingCapture, ['status' => 'processing', 'amount_capturable' => 0]],
    ['payment_intent.succeeded', PaymentIntentSucceeded::class, PaymentIntent::class, 'pi_xxxxx', PaymentIntentStatus::Succeeded, ['status' => 'processing', 'amount_capturable' => 0, 'amount_received' => 0]],
    ['payment.refunded', PaymentRefunded::class, Payment::class, 'pay_xxxxx', PaymentStatus::Paid, ['amount_refunded' => 0, 'refunded' => false]],
    ['payout.created', PayoutCreated::class, Payout::class, 'po_xxxxx', PayoutStatus::Pending],
    ['refund.created', RefundCreated::class, Refund::class, 're_xxxxx', RefundStatus::Succeeded],
    ['refund.updated', RefundUpdated::class, Refund::class, 're_xxxxx', RefundStatus::Succeeded],
    ['setup_intent.succeeded', SetupIntentSucceeded::class, SetupIntent::class, 'si_xxxxx', SetupIntentStatus::Succeeded, ['status' => 'awaiting_action']],
]);

it('reads the resources nested in a webhook', function () {
    $paidStatement = (new BillingStatementPaid(loadFixture('webhooks/billing_statement.paid.json')))->data();
    $succeededIntent = (new PaymentIntentSucceeded(loadFixture('webhooks/payment_intent.succeeded.json')))->data();
    $createdPayout = (new PayoutCreated(loadFixture('webhooks/payout.created.json')))->data();

    expect($paidStatement->paymentIntent?->status)->toBe(PaymentIntentStatus::Succeeded)
        ->and($paidStatement->lineItems[0])->toBeInstanceOf(BillingStatementLineItem::class)
        ->and($succeededIntent->latestPayment?->status)->toBe(PaymentStatus::Paid)
        ->and($createdPayout->destination?->bankName)->toBe('My Test Bank');
});
