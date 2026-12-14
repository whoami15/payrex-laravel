<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use LegionHQ\LaravelPayrex\Builders\CheckoutBuilder;
use LegionHQ\LaravelPayrex\Builders\PaymentIntentBuilder;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Enums\BillingDetailsCollection;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;

beforeEach(function () {
    Schema::create('users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('payrex_customer_id')->nullable();
        $table->timestamps();
    });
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

it('refuses to create a checkout session without a line item or a return URL', function (Closure $build, string $message) {
    Payrex::fake();

    expect(fn () => $build(Payrex::checkout())->create())->toThrow(InvalidArgumentException::class, $message);
    Payrex::assertNothingSent();
})->with([
    'no line item' => [fn (CheckoutBuilder $checkout) => $checkout->successUrl('https://shop.test/ok')->cancelUrl('https://shop.test/cancel'), 'line item'],
    'no success URL' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', 10000)->cancelUrl('https://shop.test/cancel'), 'success URL'],
    'blank success URL' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', 10000)->successUrl(' ')->cancelUrl('https://shop.test/cancel'), 'success URL'],
    'no cancel URL' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', 10000)->successUrl('https://shop.test/ok'), 'cancel URL'],
    'blank cancel URL' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', 10000)->successUrl('https://shop.test/ok')->cancelUrl(' '), 'cancel URL'],
]);

it('refuses a line item without a name, an amount or a quantity', function (Closure $addLineItem, string $message) {
    expect(fn () => $addLineItem(Payrex::checkout()))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'blank name' => [fn (CheckoutBuilder $checkout) => $checkout->item(' ', 1000), 'name cannot be empty'],
    'blank name in a list' => [fn (CheckoutBuilder $checkout) => $checkout->lineItems([['name' => ' ', 'amount' => 1000]]), 'name cannot be empty'],
    'negative amount' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', -10), 'non-negative'],
    'quantity of zero' => [fn (CheckoutBuilder $checkout) => $checkout->item('Book', 1000, 0), 'at least 1'],
]);

it('keeps the line items it has when it refuses a new list', function () {
    $checkout = Payrex::checkout()->item('Original', 2500);

    expect(fn () => $checkout->lineItems([['name' => 'Valid', 'amount' => 3000], ['name' => ' ', 'amount' => 1000]]))
        ->toThrow(InvalidArgumentException::class)
        ->and($checkout->toArray()['line_items'])->toBe([['name' => 'Original', 'amount' => 2500, 'quantity' => 1]]);
});

it('takes line items and payment methods from a collection', function () {
    Payrex::fake();

    Payrex::checkout()
        ->lineItems(collect([['name' => 'Book', 'amount' => 50000]]))
        ->paymentMethods(collect([PaymentMethodType::Card, PaymentMethodType::QrPh]))
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->create();

    Payrex::assertSent('POST checkout_sessions', [
        'line_items' => [['name' => 'Book', 'amount' => 50000, 'quantity' => 1]],
        'payment_methods' => ['card', 'qrph'],
    ]);
});

it('keeps a field of a line item it does not know', function () {
    $builder = Payrex::checkout()->lineItems([['name' => 'Widget', 'amount' => 10000, 'sku' => 'W-01']]);

    expect($builder->toArray()['line_items'][0])->toHaveKey('sku', 'W-01');
});

it('creates a payment intent', function () {
    Payrex::fake();

    $paymentIntent = Payrex::paymentIntent(25000)
        ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::BdoInstallment])
        ->manualCapture()
        ->bdoInstallment([InstallmentType::Zero], ['3', '6'])
        ->withMetadata('order_id', 99)
        ->create();

    expect($paymentIntent)->toBeInstanceOf(PaymentIntent::class)
        ->and($paymentIntent->amount)->toBe(25000);

    Payrex::assertSentExactly('POST payment_intents', [
        'amount' => 25000,
        'currency' => 'PHP',
        'payment_methods' => ['card', 'bdo_installment'],
        'payment_method_options' => [
            'card' => ['capture_type' => 'manual'],
            'bdo_installment' => ['installment_types' => ['zero'], 'payment_terms' => ['3', '6']],
        ],
        'metadata' => ['order_id' => 99],
    ]);
});

it('sends the last value given for a parameter', function () {
    Payrex::fake();

    Payrex::paymentIntent(25000)->withParam('currency', 'USD')->currency('PHP')->create();

    Payrex::assertSent('POST payment_intents', ['currency' => 'PHP']);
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

it('creates the customer of a model when it creates the payment, not before', function () {
    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com']);

    $builder = Payrex::paymentIntent(50000)->forCustomer($user);

    Payrex::assertNothingSent();

    $builder->create();

    Payrex::assertSent('POST customers', ['name' => 'Ana', 'email' => 'ana@example.com']);
    Payrex::assertSent('POST payment_intents', ['customer_id' => 'cus_fake_1']);
    expect($user->fresh()->payrex_customer_id)->toBe('cus_fake_1');
});

it('creates the customer of a model with the createAsPayrexCustomer() of that model', function () {
    Payrex::fake();

    $userClass = new class extends Model
    {
        use HasPayrexCustomer {
            createAsPayrexCustomer as createDefaultPayrexCustomer;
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
            return $this->createDefaultPayrexCustomer(billingStatementPrefix: 'ACME');
        }
    };

    Payrex::paymentIntent(50000)
        ->forCustomer($userClass::create(['name' => 'Ana', 'email' => 'ana@example.com']))
        ->create();

    Payrex::assertSent('POST customers', ['billing_statement_prefix' => 'ACME']);
});

it('starts a checkout and a payment intent for the customer of a model', function () {
    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => 'Juan', 'email' => 'juan@example.com', 'payrex_customer_id' => 'cus_99']);

    $user->payrexCheckout()
        ->item('Subscription', 99900)
        ->successUrl('https://app.test/ok')
        ->cancelUrl('https://app.test/cancel')
        ->create();
    $user->payrexPaymentIntent(50000)->create();

    Payrex::assertSent('POST checkout_sessions', ['customer_id' => 'cus_99']);
    Payrex::assertSent('POST payment_intents', ['amount' => 50000, 'customer_id' => 'cus_99']);
});

it('keeps numeric metadata keys and replaces a repeated one', function () {
    Payrex::fake();

    Payrex::paymentIntent(5000)
        ->withParam('metadata', ['1042' => 'draft', '7' => 'kept'])
        ->metadata(['1042' => 'order', '2026' => 'year'])
        ->withMetadata('2026', 'fiscal year')
        ->create();

    Payrex::checkout()
        ->item('Widget', 10000)
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->metadata(['1042' => 'first'])
        ->metadata(['1042' => 'second'])
        ->create();

    Payrex::assertSent('POST payment_intents', ['metadata' => ['1042' => 'order', '7' => 'kept', '2026' => 'fiscal year']]);
    Payrex::assertSent('POST checkout_sessions', ['metadata' => ['1042' => 'second']]);
});

it('sends every metadata entry given with withParam() alongside withMetadata()', function () {
    Payrex::fake();

    Payrex::paymentIntent(10000)
        ->withParam('metadata', [
            'due' => new DateTimeImmutable('2026-12-22 10:00:00 UTC'),
            'plan' => ['name' => 'pro'],
            'channel' => PaymentMethodType::Card,
            'note' => str('priority'),
        ])
        ->withMetadata('order_id', '42')
        ->create();

    Payrex::assertSent('POST payment_intents', [
        'metadata.due' => 1797933600,
        'metadata.plan.name' => 'pro',
        'metadata.channel' => 'card',
        'metadata.note' => 'priority',
        'metadata.order_id' => '42',
    ]);
});

it('replaces an earlier list with named keys whole', function (Closure $build, string $param, array $sent) {
    Payrex::fake();

    $build(Payrex::paymentIntent(10000))->create();

    Payrex::assertSent('POST payment_intents', ["payment_method_options.{$param}" => $sent]);
})->with([
    'BINs' => [fn (PaymentIntentBuilder $builder) => $builder->allowedBins(['visa' => '411111'])->allowedBins(['mastercard' => '522222']), 'card.allowed_bins', ['522222']],
    'funding' => [fn (PaymentIntentBuilder $builder) => $builder->allowedFunding(['first' => 'credit'])->allowedFunding(['second' => 'debit']), 'card.allowed_funding', ['debit']],
    'installment types' => [fn (PaymentIntentBuilder $builder) => $builder->bdoInstallment(['first' => 'regular'])->bdoInstallment(['second' => 'zero_interest']), 'bdo_installment.installment_types', ['zero_interest']],
    'payment terms' => [fn (PaymentIntentBuilder $builder) => $builder->bdoInstallment(paymentTerms: ['short' => 3])->bdoInstallment(paymentTerms: ['long' => 12]), 'bdo_installment.payment_terms', [12]],
]);

it('replaces an earlier list of allowed BINs whole instead of mixing the two lists', function () {
    Payrex::fake();

    Payrex::paymentIntent(10000)
        ->allowedBins(['411111', '522222'])
        ->allowedBins(['433333'])
        ->create();

    Payrex::assertSent('POST payment_intents', ['payment_method_options.card.allowed_bins' => ['433333']]);
});

it('adds payment method options to the ones it has', function (Closure $setOptions) {
    Payrex::fake();

    $setOptions(Payrex::paymentIntent(10000))->create();

    Payrex::assertSent('POST payment_intents', [
        'payment_method_options' => ['card' => ['capture_type' => 'manual', 'allowed_bins' => ['433333']]],
    ]);
})->with([
    'method after a method' => [fn (PaymentIntentBuilder $builder) => $builder->manualCapture()->allowedBins(['433333'])],
    'data object after a method' => [fn (PaymentIntentBuilder $builder) => $builder->manualCapture()->paymentMethodOptions(PaymentMethodOptions::make(card: CardOptions::make(allowedBins: ['433333'])))],
    'method after an array with a data object' => [fn (PaymentIntentBuilder $builder) => $builder->paymentMethodOptions(['card' => CardOptions::make(captureType: CaptureType::Manual)])->allowedBins(['433333'])],
    'method after withParam()' => [fn (PaymentIntentBuilder $builder) => $builder->withParam('payment_method_options', ['card' => ['capture_type' => 'manual']])->allowedBins(['433333'])],
    'method after withParam() with a data object' => [fn (PaymentIntentBuilder $builder) => $builder->withParam('payment_method_options', ['card' => CardOptions::make(captureType: CaptureType::Manual)])->allowedBins(['433333'])],
]);

it('includes the redirect URLs and the reference ID in the toArray() of the checkout builder', function () {
    $checkout = Payrex::checkout()
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->customerReferenceId('order-1');

    expect($checkout->toArray())->toMatchArray([
        'success_url' => 'https://shop.test/ok',
        'cancel_url' => 'https://shop.test/cancel',
        'customer_reference_id' => 'order-1',
    ]);
});

it('refuses a customer it cannot use', function (Closure $customer, string $message) {
    Payrex::fake();

    expect(fn () => Payrex::paymentIntent(10000)->forCustomer($customer()))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'a blank ID' => [fn () => '  ', 'Customer ID cannot be empty.'],
    'a model without HasPayrexCustomer' => [fn () => new class extends Model {}, 'must use the HasPayrexCustomer trait'],
]);

it('sends the ID of a customer given as text or as a data object', function (Closure $customer) {
    Payrex::fake();

    $builder = Payrex::paymentIntent(10000)->forCustomer($customer());
    $builder->create();

    expect($builder->toArray()['customer_id'])->toBe('cus_1');
    Payrex::assertSent('POST payment_intents', ['customer_id' => 'cus_1']);
    Payrex::assertNotSent('POST customers');
})->with([
    'text' => [fn () => 'cus_1'],
    'data object' => [fn () => Customer::from(['id' => 'cus_1'])],
]);

it('takes a whole quantity as a float or as text in lineItems()', function (float|string $quantity) {
    $builder = Payrex::checkout()->lineItems([['name' => 'Book', 'amount' => 1000, 'quantity' => $quantity]]);

    expect($builder->toArray()['line_items'][0]['quantity'])->toBe(2);
})->with([2.0, '2']);

it('sends the image of a line item and when the session expires', function () {
    Payrex::fake();

    Payrex::checkout()
        ->item('Book', 1000, image: 'https://shop.test/book.png')
        ->successUrl('https://shop.test/ok')
        ->cancelUrl('https://shop.test/cancel')
        ->expiresAt(CarbonImmutable::parse('2026-12-31 00:00:00', 'UTC'))
        ->create();

    Payrex::assertSent('POST checkout_sessions', [
        'line_items.0.image' => 'https://shop.test/book.png',
        'expires_at' => 1798675200,
    ]);
});

it('sends payment method options given only with withParam()', function (Closure $options) {
    Payrex::fake();

    Payrex::paymentIntent(10000)->withParam('payment_method_options', $options())->create();

    Payrex::assertSent('POST payment_intents', ['payment_method_options' => ['card' => ['capture_type' => 'manual']]]);
})->with([
    'data object' => [fn () => PaymentMethodOptions::make(card: CardOptions::make(captureType: CaptureType::Manual))],
    'array' => [fn () => ['card' => ['capture_type' => 'manual']]],
]);

it('refuses an empty list instead of lifting the limit it stands for', function (Closure $create, string $name) {
    Payrex::fake();

    expect($create)->toThrow(InvalidArgumentException::class, "PayRex parameter [{$name}] is an empty list");

    Payrex::assertNothingSent();
})->with([
    'builder payment methods' => [fn () => Payrex::paymentIntent(10000)->paymentMethods([])->create(), 'payment_methods'],
    'builder BINs' => [fn () => Payrex::paymentIntent(10000)->allowedBins([])->create(), 'allowed_bins'],
    'builder funding types' => [fn () => Payrex::paymentIntent(10000)->allowedFunding([])->create(), 'allowed_funding'],
    'builder installment types' => [fn () => Payrex::paymentIntent(10000)->bdoInstallment([])->create(), 'installment_types'],
    'builder payment terms' => [fn () => Payrex::paymentIntent(10000)->bdoInstallment(paymentTerms: [])->create(), 'payment_terms'],
    'card option BINs' => [fn () => Payrex::paymentIntent(10000)->paymentMethodOptions(PaymentMethodOptions::make(CardOptions::make(allowedBins: [])))->create(), 'allowed_bins'],
    'card option funding types' => [fn () => Payrex::paymentIntent(10000)->paymentMethodOptions(PaymentMethodOptions::make(CardOptions::make(allowedFunding: [])))->create(), 'allowed_funding'],
    'BDO option installment types' => [fn () => Payrex::paymentIntent(10000)->paymentMethodOptions(PaymentMethodOptions::make(bdoInstallment: BdoInstallmentOptions::make([])))->create(), 'installment_types'],
    'BDO option payment terms' => [fn () => Payrex::paymentIntent(10000)->paymentMethodOptions(PaymentMethodOptions::make(bdoInstallment: BdoInstallmentOptions::make(paymentTerms: [])))->create(), 'payment_terms'],
    'payment settings' => [fn () => Payrex::billingStatements()->create('cus_1', paymentSettings: PaymentSettings::make([])), 'payment_methods'],
]);

it('sends no BDO installment options when none are given', function () {
    Payrex::fake();

    Payrex::paymentIntent(10000)->bdoInstallment()->create();

    Payrex::assertSent('POST payment_intents', ['payment_method_options' => null]);
});

it('shows in toArray() what create() sends', function (Closure $makeBuilder, string $request) {
    $fake = Payrex::fake();

    $builder = $makeBuilder()
        ->forCustomer('cus_1')
        ->currency('USD')
        ->paymentMethods([PaymentMethodType::Card])
        ->description('Order 42')
        ->statementDescriptor('MYSHOP')
        ->allowedBins(['411111'])
        ->allowedFunding(['credit'])
        ->bdoInstallment(paymentTerms: [3])
        ->metadata(['order_id' => '42'])
        ->withParam('brand_new_parameter', 'x');
    $builder->create();

    expect($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->hasExactParams($builder->toArray()))->toBeTrue();
    Payrex::assertSent($request, [
        'customer_id' => 'cus_1',
        'currency' => 'USD',
        'payment_methods' => ['card'],
        'description' => 'Order 42',
        'statement_descriptor' => 'MYSHOP',
        'payment_method_options' => [
            'card' => ['allowed_bins' => ['411111'], 'allowed_funding' => ['credit']],
            'bdo_installment' => ['payment_terms' => [3]],
        ],
        'metadata' => ['order_id' => '42'],
        'brand_new_parameter' => 'x',
    ]);
})->with([
    'payment intent' => [fn () => Payrex::paymentIntent(10000), 'POST payment_intents'],
    'checkout session' => [
        fn () => Payrex::checkout()
            ->item('Book', 10000)
            ->successUrl('https://shop.test/ok')
            ->cancelUrl('https://shop.test/cancel')
            ->customerReferenceId('ord-42')
            ->expiresAt(1800000000)
            ->billingDetailsCollection(BillingDetailsCollection::Always),
        'POST checkout_sessions',
    ],
]);

it('creates the customer of a model in the currency of the builder', function () {
    Payrex::fake();

    Payrex::paymentIntent(10000)
        ->forCustomer(UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com']))
        ->currency('USD')
        ->create();

    Payrex::assertSent('POST customers', ['currency' => 'USD']);
});

it('accepts a free line item', function () {
    $builder = Payrex::checkout()->lineItems([['name' => 'Free gift', 'amount' => 0]]);

    expect($builder->toArray()['line_items'])->toBe([['name' => 'Free gift', 'amount' => 0, 'quantity' => 1]]);
});

it('sends every payment method of a generator that repeats its keys', function () {
    Payrex::fake();

    $paymentMethods = function (): Generator {
        yield from ['card'];
        yield from ['gcash'];
    };

    Payrex::paymentIntent(10000)->paymentMethods($paymentMethods())->create();

    Payrex::assertSent('POST payment_intents', ['payment_methods' => ['card', 'gcash']]);
});
