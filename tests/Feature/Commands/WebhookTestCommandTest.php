<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Laravel\Prompts\Prompt;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\BillingStatementLineItemCreated;
use LegionHQ\LaravelPayrex\Events\BillingStatementPaid;
use LegionHQ\LaravelPayrex\Events\CashBalanceFundsAvailable;
use LegionHQ\LaravelPayrex\Events\CheckoutSessionExpired;
use LegionHQ\LaravelPayrex\Events\PaymentIntentAmountCapturable;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\PaymentRefunded;
use LegionHQ\LaravelPayrex\Events\PayoutCreated;
use LegionHQ\LaravelPayrex\Events\PayoutDeposited;
use LegionHQ\LaravelPayrex\Events\RefundCreated;
use LegionHQ\LaravelPayrex\Events\SetupIntentSucceeded;
use LegionHQ\LaravelPayrex\Events\WebhookReceived;

it('dispatches events for valid event type', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded'])
        ->assertSuccessful()
        ->expectsOutputToContain('Dispatched payment_intent.succeeded event successfully.');

    Event::assertDispatched(WebhookReceived::class);
    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('rejects invalid event types', function () {
    $this->artisan('payrex:webhook-test', ['type' => 'invalid.event_type'])
        ->assertFailed()
        ->expectsOutputToContain('Invalid event type: invalid.event_type');
});

it('generates correct ID prefix for payment intent events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        return str_starts_with($event->payload['id'], 'evt_test_')
            && str_starts_with($event->payload['data']['id'], 'pi_test_')
            && $event->payload['data']['resource'] === 'payment_intent';
    });
});

it('includes payment intent specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        $data = $event->payload['data'];

        return $data['amount'] === 10000
            && $data['amount_received'] === 10000
            && $data['amount_capturable'] === 0
            && $data['currency'] === 'PHP'
            && $data['status'] === 'succeeded'
            && array_key_exists('payment_methods', $data)
            && array_key_exists('latest_payment', $data)
            && array_key_exists('client_secret', $data);
    });
});

it('sets amount_capturable for manual capture events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.amount_capturable'])
        ->assertSuccessful();

    Event::assertDispatched(PaymentIntentAmountCapturable::class, function ($event) {
        return $event->payload['data']['amount_capturable'] === 10000
            && $event->payload['data']['amount_received'] === 0;
    });
});

it('includes refund specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'refund.created'])
        ->assertSuccessful();

    Event::assertDispatched(RefundCreated::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 're_test_')
            && $data['reason'] === 'requested_by_customer'
            && array_key_exists('payment_id', $data)
            && str_starts_with($data['payment_id'], 'pay_test_');
    });
});

it('includes billing statement specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement.paid'])
        ->assertSuccessful();

    Event::assertDispatched(BillingStatementPaid::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 'bstm_test_')
            && $data['status'] === 'paid'
            && array_key_exists('customer_id', $data)
            && array_key_exists('billing_statement_url', $data)
            && array_key_exists('billing_statement_number', $data)
            && array_key_exists('line_items', $data)
            && array_key_exists('customer', $data)
            && is_array($data['customer'])
            && is_array($data['payment_intent'])
            && $data['payment_intent']['status'] === 'succeeded';
    });
});

it('includes billing statement line item specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement_line_item.created'])
        ->assertSuccessful();

    Event::assertDispatched(BillingStatementLineItemCreated::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 'bstm_li_test_')
            && $data['description'] === 'Product X'
            && $data['quantity'] === 5
            && $data['unit_price'] === 10000
            && array_key_exists('billing_statement_id', $data)
            && str_starts_with($data['billing_statement_id'], 'bstm_test_');
    });
});

it('sets draft status for billing statement created events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement.created'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        $data = $event->payload['data'];

        return $data['status'] === 'draft'
            && $data['finalized_at'] === 0
            && $data['payment_intent'] === null;
    });
});

it('sets open status for billing statement finalized events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement.finalized'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        $data = $event->payload['data'];

        return $data['status'] === 'open'
            && $data['finalized_at'] > 0
            && is_array($data['payment_intent']);
    });
});

it('sets void status for billing statement voided events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement.voided'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        return $event->payload['data']['status'] === 'void';
    });
});

it('sets uncollectible status for billing statement marked_uncollectible events', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'billing_statement.marked_uncollectible'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        return $event->payload['data']['status'] === 'uncollectible';
    });
});

it('includes checkout session specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'checkout_session.expired'])
        ->assertSuccessful();

    Event::assertDispatched(CheckoutSessionExpired::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 'cs_test_')
            && $data['status'] === 'expired'
            && $data['currency'] === 'PHP'
            && array_key_exists('line_items', $data)
            && array_key_exists('url', $data)
            && array_key_exists('success_url', $data)
            && array_key_exists('cancel_url', $data)
            && array_key_exists('payment_methods', $data)
            && $data['submit_type'] === 'pay';
    });
});

it('includes payout specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payout.deposited'])
        ->assertSuccessful();

    Event::assertDispatched(PayoutDeposited::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 'po_test_')
            && $data['resource'] === 'payout'
            && $data['status'] === 'successful'
            && array_key_exists('destination', $data);
    });
});

it('includes cash balance specific fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'cash_balance.funds_available'])
        ->assertSuccessful();

    Event::assertDispatched(CashBalanceFundsAvailable::class, function ($event) {
        $data = $event->payload['data'];

        return str_starts_with($data['id'], 'cb_test_')
            && $data['resource'] === 'cash_balance'
            && $data['amount'] === 100000
            && $data['status'] === 'funds_available';
    });
});

it('returns all event types when search input is empty', function () {
    Event::fake();

    $allTypes = array_column(WebhookEventType::cases(), 'value');

    $this->artisan('payrex:webhook-test')
        ->expectsSearch(
            question: 'Search for an event type to simulate',
            answer: 'payment_intent.succeeded',
            search: '',
            answers: $allTypes,
        )
        ->assertSuccessful()
        ->expectsOutputToContain('Dispatched payment_intent.succeeded event successfully.');
});

it('prompts for event type when no argument is given', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test')
        ->expectsSearch(
            question: 'Search for an event type to simulate',
            answer: 'payment_intent.succeeded',
            search: 'payment_intent.succeeded',
            answers: ['payment_intent.succeeded'],
        )
        ->assertSuccessful()
        ->expectsOutputToContain('Dispatched payment_intent.succeeded event successfully.');

    Event::assertDispatched(WebhookReceived::class);
    Event::assertDispatched(PaymentIntentSucceeded::class);
});

it('includes previous_attributes in payload', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded'])
        ->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, function ($event) {
        return array_key_exists('previous_attributes', $event->payload)
            && is_array($event->payload['previous_attributes']);
    });
});

it('dispatches the refund, setup intent and payout events', function (string $type, string $class) {
    Event::fake();

    $this->artisan('payrex:webhook-test', ['type' => $type])->assertSuccessful();

    Event::assertDispatched($class, fn ($event) => $event->data()->id !== '');
})->with([
    ['payment.refunded', PaymentRefunded::class],
    ['setup_intent.succeeded', SetupIntentSucceeded::class],
    ['payout.created', PayoutCreated::class],
]);

it('does not dispatch a made-up event in production unless it is confirmed', function () {
    Event::fake();
    $this->app['env'] = 'production';
    Prompt::fallbackWhen(true);

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded'])
        ->expectsConfirmation('Are you sure you want to run this command?', 'no')
        ->assertFailed()
        ->expectsOutputToContain('Command cancelled.');

    Event::assertNotDispatched(PaymentIntentSucceeded::class);
});

it('dispatches in production when forced', function () {
    Event::fake();
    $this->app['env'] = 'production';

    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--force' => true])
        ->assertSuccessful();

    Event::assertDispatchedTimes(PaymentIntentSucceeded::class, 1);
});

it('sets the fields given with --data on the event resource, with dot paths for nested fields', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', [
        'type' => 'payment_intent.succeeded',
        '--data' => ['metadata.order_id=1042', 'amount=99900'],
    ])->assertSuccessful();

    Event::assertDispatched(PaymentIntentSucceeded::class, fn (PaymentIntentSucceeded $event) => $event->data()->metadata === ['order_id' => '1042']
        && $event->data()->amount === 99900
        && $event->data()->amountReceived === 99900);
});

it('reads a --data value up to its end, equals signs included', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', [
        'type' => 'payment_intent.succeeded',
        '--data' => ['description=Order=1042'],
    ])->assertSuccessful();

    Event::assertDispatched(PaymentIntentSucceeded::class, fn (PaymentIntentSucceeded $event) => $event->data()->description === 'Order=1042');
});

it('rejects a --data value that is not key=value', function (string $field) {
    Event::fake();

    $this->artisan('payrex:webhook-test', [
        'type' => 'payment_intent.succeeded',
        '--data' => [$field],
    ])
        ->assertFailed()
        ->expectsOutputToContain("Invalid --data value: {$field}");

    Event::assertNotDispatched(WebhookReceived::class);
})->with(['order_id', '=1042']);

it('keeps the other fields of a nested object a --data dot path sets', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', [
        'type' => 'payment_intent.succeeded',
        '--data' => ['customer.email=maria@example.com'],
    ])->assertSuccessful();

    Event::assertDispatched(PaymentIntentSucceeded::class, fn (PaymentIntentSucceeded $event) => $event->data()->customer?->email === 'maria@example.com'
        && $event->data()->customer->name === 'Juan Dela Cruz'
        && str_starts_with((string) $event->data()->customerId, 'cus_test_'));
});

it('sends whole numbers, true, false and null as their types, and metadata as text', function () {
    Event::fake();

    $this->artisan('payrex:webhook-test', [
        'type' => 'payment.refunded',
        '--data' => ['amount=5000', 'refunded=false', 'description=null', 'metadata.order_id=1042', 'remarks=0042'],
    ])->assertSuccessful();

    Event::assertDispatched(WebhookReceived::class, fn (WebhookReceived $event) => $event->payload['data']['amount'] === 5000
        && $event->payload['data']['refunded'] === false
        && $event->payload['data']['description'] === null
        && $event->payload['data']['metadata'] === ['order_id' => '1042']
        && $event->payload['data']['remarks'] === '0042');
});

it('fails cleanly when non-interactive without a type or given malformed or empty-id --data flags', function () {
    $this->artisan('payrex:webhook-test', ['--no-interaction' => true])->assertFailed();
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['.bad=1']])->assertFailed();
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['id=null']])->assertFailed()->expectsOutputToContain('cannot be empty');
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['id=true']])->assertFailed()->expectsOutputToContain('cannot be empty');
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['   =1']])->assertFailed()->expectsOutputToContain('Invalid --data value');
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['metadata. =1']])->assertFailed()->expectsOutputToContain('Invalid --data value');
    $this->artisan('payrex:webhook-test', ['type' => 'payment_intent.succeeded', '--data' => ['id.sub=foo']])->assertFailed()->expectsOutputToContain('must be a scalar value');
});
