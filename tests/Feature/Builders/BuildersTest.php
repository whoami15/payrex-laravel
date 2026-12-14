<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SubmitType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;

afterEach(function () {
    PayrexClient::flushMacros();
});

it('builds and redirects a checkout session fluently with Conditionable', function () {
    Payrex::fake();

    $redirect = Payrex::checkout()
        ->item('Pro Plan', 99900, 1, description: 'Monthly')
        ->item('Setup Fee', 5000, 2)
        ->successUrl('https://shop.test/success')
        ->cancelUrl('https://shop.test/cancel')
        ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash])
        ->customerReferenceId('ord-42')
        ->description('Order #42')
        ->statementDescriptor('MYSHOP')
        ->billingDetailsCollection(BillingDetailsCollection::Always)
        ->submitType(SubmitType::Pay)
        ->when(true, fn ($builder) => $builder->manualCapture())
        ->metadata(['order_id' => 42])
        ->withMetadata('source', 'web')
        ->redirect();

    expect($redirect)->toBeInstanceOf(PayrexRedirect::class)
        ->and($redirect->url)->toStartWith('https://checkout.payrexhq.com/');

    Payrex::assertSent('POST checkout_sessions', [
        'line_items.0.name' => 'Pro Plan',
        'line_items.0.amount' => 99900,
        'line_items.1.name' => 'Setup Fee',
        'line_items.1.quantity' => 2,
        'success_url' => 'https://shop.test/success',
        'cancel_url' => 'https://shop.test/cancel',
        'payment_method_options.card.capture_type' => 'manual',
        'metadata.order_id' => '42',
        'metadata.source' => 'web',
    ]);
});

it('validates required checkout builder fields, line item shapes, atomicity, and expiresIn()', function () {
    $this->travelTo(CarbonImmutable::parse('2026-06-01 10:00:00', 'UTC'));
    Payrex::fake();

    expect(fn () => Payrex::checkout()->create())->toThrow(InvalidArgumentException::class, 'line item')
        ->and(fn () => Payrex::checkout()->item('Item', 5000)->create())->toThrow(InvalidArgumentException::class, 'success URL')
        ->and(fn () => Payrex::checkout()->item('Item', 5000)->successUrl('https://a.test/ok')->create())->toThrow(InvalidArgumentException::class, 'cancel URL')
        ->and(fn () => Payrex::checkout()->item('', 1000))->toThrow(InvalidArgumentException::class, 'name cannot be empty')
        ->and(fn () => Payrex::checkout()->item('   ', 1000))->toThrow(InvalidArgumentException::class, 'name cannot be empty')
        ->and(fn () => Payrex::checkout()->lineItems([['name' => ' ', 'amount' => 1000, 'quantity' => 1]]))->toThrow(InvalidArgumentException::class, 'name cannot be empty')
        ->and(fn () => Payrex::checkout()->lineItems([['name' => 'Book', 'amount' => -10, 'quantity' => 1]]))->toThrow(InvalidArgumentException::class, 'non-negative')
        ->and(fn () => Payrex::checkout()->lineItems([['name' => 'Book', 'amount' => 1000, 'quantity' => 0]]))->toThrow(InvalidArgumentException::class, 'at least 1')
        ->and(fn () => Payrex::checkout()->lineItems([['name' => 'Missing Amount']]))->toThrow(InvalidArgumentException::class, 'integer "amount"')
        ->and(fn () => Payrex::checkout()->lineItems([['amount' => 1000]]))->toThrow(InvalidArgumentException::class, 'string "name"')
        ->and(fn () => Payrex::checkout()->expiresIn(0))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Payrex::checkout()->expiresIn(CarbonInterval::minutes(0)))->toThrow(InvalidArgumentException::class, 'future')
        ->and(fn () => Payrex::checkout()->expiresIn(CarbonInterval::minutes(-15)))->toThrow(InvalidArgumentException::class, 'future');

    // Atomic lineItems() preserves previous items when a later item fails validation
    $checkout = Payrex::checkout()->item('Original', 2500);
    expect(fn () => $checkout->lineItems([
        ['name' => 'Valid Replacement', 'amount' => 3000],
        ['name' => '   ', 'amount' => 1000],
    ]))->toThrow(InvalidArgumentException::class);

    expect($checkout->toArray()['line_items'])->toBe([
        ['name' => 'Original', 'amount' => 2500, 'quantity' => 1],
    ]);

    Payrex::assertNothingSent();

    // Iterable Collections and expiresIn() work cleanly
    Payrex::checkout()
        ->lineItems(collect([['name' => 'Book', 'amount' => 50000]]))
        ->paymentMethods(collect([PaymentMethodType::Card, PaymentMethodType::QrPh]))
        ->expiresIn(45)
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->create();

    Payrex::assertSent('POST checkout_sessions', [
        'line_items.0.name' => 'Book',
        'line_items.0.quantity' => 1,
        'payment_methods' => ['card', 'qrph'],
        'expires_at' => CarbonImmutable::parse('2026-06-01 10:45:00', 'UTC')->getTimestamp(),
    ]);

    Payrex::checkout()
        ->item('Book', 50000)
        ->expiresIn(CarbonInterval::hours(2))
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->create();

    Payrex::assertSent('POST checkout_sessions', [
        'expires_at' => CarbonImmutable::parse('2026-06-01 12:00:00', 'UTC')->getTimestamp(),
    ]);
});

it('builds a payment intent fluently, supports iterable paymentMethods, and merges withParam metadata and payment_method_options', function () {
    Payrex::fake([
        'GET payment_intents/*' => ['amount_capturable' => 25000],
    ]);

    $builder = Payrex::paymentIntent(25000)
        ->withParams([
            'description' => 'From params',
            'statement_descriptor' => 'RAWDESC',
            'currency' => 'USD',
            'metadata' => ['from_param' => 'yes', 'shared' => 'old'],
            'payment_method_options' => ['card' => ['allowed_bins' => ['411111']]],
        ])
        ->currency('PHP')
        ->paymentMethods(collect([PaymentMethodType::Card, PaymentMethodType::BdoInstallment]))
        ->manualCapture()
        ->bdoInstallment([InstallmentType::Zero], ['3', '6'])
        ->withMetadata('shared', 'new')
        ->withMetadata('order_id', 99);

    expect($builder->toArray())->toMatchArray([
        'amount' => 25000,
        'description' => 'From params',
        'statement_descriptor' => 'RAWDESC',
        'currency' => 'PHP',
        'metadata' => ['from_param' => 'yes', 'shared' => 'new', 'order_id' => 99],
    ])->and($builder->toArray()['payment_method_options']['card'])->toMatchArray([
        'allowed_bins' => ['411111'],
        'capture_type' => CaptureType::Manual,
    ]);

    $intent = $builder->create();

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->formattedAmount())->toBe('₱250.00');

    Payrex::assertSent('POST payment_intents', [
        'amount' => 25000,
        'currency' => 'PHP',
        'payment_method_options.card.capture_type' => 'manual',
        'payment_method_options.card.allowed_bins' => ['411111'],
        'payment_method_options.bdo_installment.payment_terms' => ['3', '6'],
        'metadata.from_param' => 'yes',
        'metadata.shared' => 'new',
        'metadata.order_id' => '99',
    ]);

    Payrex::paymentIntents()->capture('pi_hold_1');
    Payrex::assertSent('POST payment_intents/pi_hold_1/capture', ['amount' => 25000]);
});

it('accepts typed DTOs as write inputs on resource methods', function () {
    Payrex::fake();

    Payrex::customers()->create(
        name: 'Juan',
        email: 'juan@example.com',
        billingDetails: BillingDetails::from(['phone' => '09171234567', 'address' => ['city' => 'Makati', 'country' => 'PH']]),
    );

    Payrex::billingStatements()->update(
        'bstm_1',
        paymentSettings: PaymentSettings::from(['payment_methods' => ['card', 'gcash']]),
    );

    Payrex::paymentIntents()->create(
        10000,
        paymentMethodOptions: PaymentMethodOptions::from(['card' => ['capture_type' => 'manual']]),
    );

    Payrex::assertSent('POST customers', ['billing_details.phone' => '09171234567', 'billing_details.address.city' => 'Makati']);
    Payrex::assertSent('PUT billing_statements/bstm_1', ['payment_settings.payment_methods' => ['card', 'gcash']]);
    Payrex::assertSent('POST payment_intents', ['payment_method_options.card.capture_type' => 'manual']);
});

it('exposes publicKey, mode helpers, amount helpers, dispatchWebhook, and PayrexClient Macroable', function () {
    expect(Payrex::publicKey())->toBe('pk_test_12345')
        ->and(Payrex::isTestMode())->toBeTrue()
        ->and(Payrex::isLiveMode())->toBeFalse()
        ->and(Payrex::toCentavos(19.99))->toBe(1999)
        ->and(Payrex::toMajor(1999))->toBe(19.99)
        ->and(Payrex::toDecimal(1999))->toBe('19.99')
        ->and(Payrex::formatAmount(1999))->toBe('₱19.99');

    $liveClient = PayrexClient::make(secretKey: 'sk_live_abc', publicKey: 'pk_live_abc');
    expect($liveClient->isLiveMode())->toBeTrue()
        ->and($liveClient->isTestMode())->toBeFalse()
        ->and($liveClient->publicKey())->toBe('pk_live_abc');

    Event::fake([PaymentIntentSucceeded::class]);
    $event = WebhookPayload::event(PaymentIntentSucceeded::class);
    Payrex::dispatchWebhook($event);
    Event::assertDispatched(PaymentIntentSucceeded::class);

    PayrexClient::macro('pingMacro', fn (): string => 'pong');
    expect(Payrex::pingMacro())->toBe('pong');

    $payment = Payment::from(['id' => 'pay_1', 'amount' => 149900, 'net_amount' => 145000, 'fee' => 4900, 'currency' => 'PHP']);
    expect($payment->formattedAmount())->toBe('₱1,499.00')
        ->and($payment->formattedNetAmount())->toBe('₱1,450.00')
        ->and($payment->formattedFee())->toBe('₱49.00');
});

it('defers forCustomer(Model) until create(), honors custom createAsPayrexCustomer overrides, and propagates tenant secret keys', function () {
    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $table): void {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('payrex_customer_id')->nullable();
        $table->timestamps();
    });

    Payrex::fake();

    $customUserClass = new class extends Model
    {
        use HasPayrexCustomer {
            createAsPayrexCustomer as baseCreateAsPayrexCustomer;
        }

        protected $table = 'users';

        protected $guarded = [];

        public function createAsPayrexCustomer(
            ?string $name = null,
            ?string $email = null,
            ?string $currency = null,
            BillingDetails|array|null $billingDetails = null,
            ?string $billingStatementPrefix = null,
            ?int $nextBillingStatementSequenceNumber = null,
            ?array $metadata = null,
            array $params = [],
        ): Customer {
            return $this->baseCreateAsPayrexCustomer(
                name: $name,
                email: $email,
                currency: $currency,
                billingDetails: $billingDetails,
                billingStatementPrefix: $billingStatementPrefix ?? 'ACME',
                nextBillingStatementSequenceNumber: $nextBillingStatementSequenceNumber,
                metadata: [...($metadata ?? []), 'tenant_override' => 'yes'],
                params: $params,
            );
        }
    };

    $user = $customUserClass::create(['name' => 'Custom Tenant User', 'email' => 'custom@example.com']);

    $builder = Payrex::withSecretKey('sk_test_tenant_override')
        ->checkout()
        ->forCustomer($user)
        ->item('Annual Plan', 50000)
        ->manualCapture()
        ->allowedBins(['424242'])
        ->allowedFunding(['credit'])
        ->withParam('custom_flag', true);

    // No network request or DB mutation happens before create()
    Payrex::assertNothingSent();
    expect($user->fresh()->payrex_customer_id)->toBeNull()
        ->and(json_encode($builder->__debugInfo()))->not->toContain('sk_test_tenant_override');

    $builder->successUrl('https://tenant.test/ok')->cancelUrl('https://tenant.test/cancel')->create();

    Payrex::assertSentWithSecretKey('sk_test_tenant_override', 'POST customers', [
        'name' => 'Custom Tenant User',
        'email' => 'custom@example.com',
        'billing_statement_prefix' => 'ACME',
        'metadata.tenant_override' => 'yes',
    ]);
    Payrex::assertSentWithSecretKey('sk_test_tenant_override', 'POST checkout_sessions', [
        'customer_id' => 'cus_fake_1',
        'payment_method_options.card.capture_type' => 'manual',
        'payment_method_options.card.allowed_bins' => ['424242'],
        'payment_method_options.card.allowed_funding' => ['credit'],
        'custom_flag' => 'true',
    ]);
    expect($user->fresh()->payrex_customer_id)->toBe('cus_fake_1');

    // Verify withPayrexClient restores previous client even after an exception
    $tenantClient = Payrex::withSecretKey('sk_test_temporary');
    expect(fn () => $user->withPayrexClient($tenantClient, function (): never {
        throw new RuntimeException('boom');
    }))->toThrow(RuntimeException::class, 'boom');

    $user->asPayrexCustomer();
    Payrex::assertSent(fn (RecordedRequest $request): bool => $request->is('GET', 'customers/cus_fake_1') && $request->secretKey === null);
});

it('supports HasPayrexCustomer fluent checkout, payment intent, PaymentMethod DTO charging, and unsaved model guard', function () {
    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('payrex_customer_id')->nullable();
        $table->timestamps();
    });

    Payrex::fake();

    $unsaved = new UserWithPayrexCustomer(['name' => 'Unsaved', 'email' => 'u@example.com']);
    expect(fn () => $unsaved->createAsPayrexCustomer())->toThrow(LogicException::class, 'Save UserWithPayrexCustomer before creating a PayRex customer.');

    $user = UserWithPayrexCustomer::create(['name' => 'Juan', 'email' => 'juan@example.com', 'payrex_customer_id' => 'cus_99']);

    $session = $user->payrexCheckout()
        ->item('Subscription', 99900)
        ->successUrl('https://app.test/ok')
        ->cancelUrl('https://app.test/cancel')
        ->create();

    expect($session)->toBeInstanceOf(CheckoutSession::class);
    Payrex::assertSent('POST checkout_sessions', ['customer_id' => 'cus_99']);

    $user->payrexPaymentIntent(50000)->description('Top-up')->create();
    Payrex::assertSent('POST payment_intents', ['amount' => 50000, 'customer_id' => 'cus_99', 'description' => 'Top-up']);

    $savedMethod = PaymentMethod::from(['id' => 'pm_gcash_1', 'type' => 'gcash']);
    $user->chargeWithPayrex(25000, $savedMethod);

    Payrex::assertSent('POST payment_intents', ['amount' => 25000, 'customer_id' => 'cus_99', 'payment_methods' => ['gcash']]);
    Payrex::assertSent('POST payment_intents/*/attach', ['payment_method_id' => 'pm_gcash_1']);

    $user->deletePayrexPaymentMethod($savedMethod);
    Payrex::assertSent('DELETE customers/cus_99/payment_methods/pm_gcash_1');
});

it('merges BackedEnum/Stringable metadata, nested DataObject options, withParam currency on customer creation, and extra line item keys in PaymentBuilder', function () {
    Schema::dropIfExists('users');
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('payrex_customer_id')->nullable();
        $table->timestamps();
    });

    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => 'Builder User', 'email' => 'builder@example.com']);

    $builder = Payrex::checkout()
        ->forCustomer($user)
        ->withParam('currency', 'USD')
        ->withParam('metadata', ['channel' => PaymentMethodType::Card, 'note' => str('priority')])
        ->withMetadata('order_id', 99)
        ->paymentMethodOptions(['card' => CardOptions::make(captureType: CaptureType::Manual)])
        ->allowedBins(['424242'])
        ->lineItems([['name' => 'Widget', 'amount' => 10000, 'quantity' => 1, 'sku' => 'W-01']])
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel');

    $payload = $builder->toArray();
    expect($payload['metadata'])->toBe(['channel' => 'card', 'note' => 'priority', 'order_id' => 99])
        ->and($payload['payment_method_options'])->toBe(['card' => ['capture_type' => 'manual', 'allowed_bins' => ['424242']]])
        ->and($payload['line_items'][0])->toHaveKey('sku', 'W-01');

    $builder->create();

    Payrex::assertSent('POST customers', ['currency' => 'USD']);
    Payrex::assertSent('POST checkout_sessions', ['currency' => 'USD', 'metadata.channel' => 'card', 'metadata.note' => 'priority']);
});
