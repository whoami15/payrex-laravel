<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Tests\Models\MerchantWithCustomColumn;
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

it('creates a customer in PayRex and stores the ID on the model', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/created.json'))]);

    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);
    $customer = $user->createAsPayrexCustomer();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->id)->toBe('cus_xxxxx')
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_xxxxx');
});

it('uses the model name and email as defaults when creating a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/created.json'))]);

    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);
    $user->createAsPayrexCustomer();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.payrexhq.com/customers'
            && $request->method() === 'POST'
            && $request['name'] === 'Juan Dela Cruz'
            && $request['email'] === 'juan@example.com'
            && $request['currency'] === 'PHP';
    });
});

it('allows params to override defaults when creating a customer', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/created.json'))]);

    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);
    $user->createAsPayrexCustomer(name: 'Custom Name', email: 'custom@example.com');

    Http::assertSent(function ($request) {
        return $request['name'] === 'Custom Name'
            && $request['email'] === 'custom@example.com';
    });
});

it('throws when creating a customer that already has a PayRex ID', function () {
    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_existing',
    ]);

    $user->createAsPayrexCustomer();
})->throws(CustomerAlreadyCreatedException::class, 'already has PayRex customer [cus_existing].');

it('keeps the customer exceptions catchable as LogicException', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    expect(fn () => $user->asPayrexCustomer())->toThrow(LogicException::class)
        ->and(CustomerAlreadyCreatedException::forModel($user, 'cus_1'))->toBeInstanceOf(LogicException::class);
});

it('creates the customer in createOrGetPayrexCustomer when the model has none', function () {
    $fake = Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    $customer = $user->createOrGetPayrexCustomer(metadata: ['plan' => 'pro']);

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($user->fresh()->payrex_customer_id)->toBe($customer->id)
        ->and($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('POST', 'customers'))->toBeTrue()
        ->and($fake->recorded()[0]['metadata'])->toBe(['plan' => 'pro']);
});

it('retrieves the existing customer in createOrGetPayrexCustomer', function () {
    $fake = Payrex::fake();
    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_existing',
    ]);

    $customer = $user->createOrGetPayrexCustomer(metadata: ['plan' => 'pro']);

    expect($customer->id)->toBe('cus_existing')
        ->and($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('GET', 'customers/cus_existing'))->toBeTrue();
});

it('retrieves the PayRex customer for the model', function () {
    Http::fake([
        'https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/created.json')),
    ]);

    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_xxxxx',
    ]);

    $customer = $user->asPayrexCustomer();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->id)->toBe('cus_xxxxx');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
            && $request->method() === 'GET';
    });
});

it('throws when retrieving a PayRex customer without an ID', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    $user->asPayrexCustomer();
})->throws(CustomerNotCreatedException::class, 'has no PayRex customer yet. Call createAsPayrexCustomer() first.');

it('updates the PayRex customer for the model', function () {
    Http::fake([
        'https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/updated.json')),
    ]);

    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_xxxxx',
    ]);

    $customer = $user->updatePayrexCustomer(name: 'Juan Dela Cruz Jr.');

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->name)->toBe('Juan Dela Cruz Jr.');

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
            && $request->method() === 'PUT'
            && $request['name'] === 'Juan Dela Cruz Jr.';
    });
});

it('throws when updating a PayRex customer without an ID', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    $user->updatePayrexCustomer(name: 'New Name');
})->throws(CustomerNotCreatedException::class, 'has no PayRex customer yet. Call createAsPayrexCustomer() first.');

it('sends the model name and email to its PayRex customer', function () {
    Payrex::fake();

    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_xxxxx',
    ]);
    $user->update(['name' => 'Juan Dela Cruz Jr.', 'email' => 'juan.jr@example.com']);

    $customer = $user->syncPayrexCustomerDetails();

    expect($customer)->toBeInstanceOf(Customer::class)
        ->and($customer->name)->toBe('Juan Dela Cruz Jr.')
        ->and($customer->email)->toBe('juan.jr@example.com');

    Payrex::assertSentExactly('PUT customers/cus_xxxxx', ['name' => 'Juan Dela Cruz Jr.', 'email' => 'juan.jr@example.com']);
});

it('leaves a detail the model does not have as it is in PayRex when syncing', function () {
    Payrex::fake();

    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => '', 'payrex_customer_id' => 'cus_xxxxx']);

    $user->syncPayrexCustomerDetails();

    Payrex::assertSentExactly('PUT customers/cus_xxxxx', ['name' => 'Juan Dela Cruz']);
});

it('throws when syncing a model without a PayRex customer', function () {
    Payrex::fake();

    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    expect(fn () => $user->syncPayrexCustomerDetails())->toThrow(CustomerNotCreatedException::class);

    Payrex::assertNothingSent();
});

it('deletes the PayRex customer and clears the ID on the model', function () {
    Http::fake([
        'https://api.payrexhq.com/customers/cus_xxxxx' => Http::response(loadFixture('customer/deleted.json')),
    ]);

    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_xxxxx',
    ]);

    $result = $user->deleteAsPayrexCustomer();

    expect($result)->toBeInstanceOf(DeletedResource::class)
        ->and($result->deleted)->toBeTrue()
        ->and($user->fresh()->payrex_customer_id)->toBeNull();

    Http::assertSent(function ($request) {
        return $request->url() === 'https://api.payrexhq.com/customers/cus_xxxxx'
            && $request->method() === 'DELETE';
    });
});

it('throws when deleting a PayRex customer without an ID', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    $user->deleteAsPayrexCustomer();
})->throws(CustomerNotCreatedException::class, 'has no PayRex customer yet. Call createAsPayrexCustomer() first.');

it('returns the PayRex customer ID from the model', function () {
    $user = UserWithPayrexCustomer::create([
        'name' => 'Juan Dela Cruz',
        'email' => 'juan@example.com',
        'payrex_customer_id' => 'cus_xxxxx',
    ]);

    expect($user->payrexCustomerId())->toBe('cus_xxxxx')
        ->and($user->hasPayrexCustomerId())->toBeTrue();
});

it('returns null when the model has no PayRex customer ID', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    expect($user->payrexCustomerId())->toBeNull()
        ->and($user->hasPayrexCustomerId())->toBeFalse();
});

it('reads name and email from the model attributes', function () {
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    expect($user->payrexCustomerName())->toBe('Juan Dela Cruz')
        ->and($user->payrexCustomerEmail())->toBe('juan@example.com');
});

it('returns the default column name for the PayRex customer ID', function () {
    $user = new UserWithPayrexCustomer;

    expect($user->payrexCustomerIdColumn())->toBe('payrex_customer_id');
});

it('supports a custom column name for the PayRex customer ID', function () {
    Http::fake(['https://api.payrexhq.com/customers' => Http::response(loadFixture('customer/created.json'))]);

    Schema::create('merchants', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('prx_id')->nullable();
        $table->timestamps();
    });

    $merchant = MerchantWithCustomColumn::create(['name' => 'Test Merchant', 'email' => 'merchant@example.com']);
    $merchant->createAsPayrexCustomer();

    expect($merchant->payrexCustomerIdColumn())->toBe('prx_id')
        ->and($merchant->fresh()->prx_id)->toBe('cus_xxxxx');
});

function payrexUser(?string $customerId = 'cus_123'): UserWithPayrexCustomer
{
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);
    $user->forceFill(['payrex_customer_id' => $customerId])->save();

    return $user;
}

it('creates a setup intent for the model customer', function () {
    Payrex::fake();

    $intent = payrexUser()->createPayrexSetupIntent(usage: SetupIntentUsage::OffSession, params: ['customer_id' => 'cus_someone_else']);

    expect($intent)->toBeInstanceOf(SetupIntent::class);

    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('POST', 'setup_intents')
        && $request['customer_id'] === 'cus_123'
        && $request['usage'] === 'off_session');
});

it('lists and deletes the saved payment methods of the model customer', function () {
    Payrex::fake();
    $user = payrexUser();

    $methods = $user->payrexPaymentMethods(limit: 5);
    $deleted = $user->deletePayrexPaymentMethod('pm_1');

    expect($methods->data[0])->toBeInstanceOf(PaymentMethod::class)
        ->and($deleted->id)->toBe('pm_1');

    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('GET', 'customers/cus_123/payment_methods') && $request['limit'] === 5);
    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('DELETE', 'customers/cus_123/payment_methods/pm_1'));
});

it('creates a customer session for the model customer', function () {
    Payrex::fake();

    $session = payrexUser()->createPayrexCustomerSession(
        components: ['payment_element' => ['payment_method_redisplay' => 'enabled']],
    );

    expect($session)->toBeInstanceOf(CustomerSession::class);

    Payrex::assertSent(fn (RecordedRequest $request) => $request->is('POST', 'customer_sessions')
        && $request['customer_id'] === 'cus_123'
        && $request['components']['payment_element']['payment_method_redisplay'] === 'enabled');
});

it('charges a saved payment method by creating an intent and attaching the method', function () {
    $fake = Payrex::fake(['POST payment_intents/*/attach' => ['status' => 'processing', 'payment_method_id' => 'pm_1']]);

    $intent = payrexUser()->chargeWithPayrex(15000, 'pm_1', description: 'Monthly plan', params: ['amount' => 1]);

    $recorded = $fake->recorded();

    expect($intent)->toBeInstanceOf(PaymentIntent::class)
        ->and($intent->status)->toBe(PaymentIntentStatus::Processing)
        ->and($recorded)->toHaveCount(2)
        ->and($recorded[0]->is('POST', 'payment_intents'))->toBeTrue()
        ->and($recorded[0]['amount'])->toBe(15000)
        ->and($recorded[0]['customer_id'])->toBe('cus_123')
        ->and($recorded[0]['currency'])->toBe('PHP')
        ->and($recorded[0]['description'])->toBe('Monthly plan')
        ->and($recorded[1]->is('POST', 'payment_intents/pi_xxxxx/attach'))->toBeTrue()
        ->and($recorded[1]['payment_method_id'])->toBe('pm_1');
});

it('does not attach when creating the payment intent fails', function () {
    $fake = Payrex::fake(['POST payment_intents' => PayrexFake::error(400, 'parameter_below_minimum', 'Provide a value greater than or equal 2000 for amount.', 'amount')]);
    $user = payrexUser();

    expect(fn () => $user->chargeWithPayrex(5, 'pm_1'))->toThrow(InvalidRequestException::class)
        ->and($fake->recorded())->toHaveCount(1);
});

it('requires a PayRex customer ID for saved payment method calls', function (string $method, array $arguments) {
    Payrex::fake();
    $user = payrexUser(null);

    expect(fn () => $user->{$method}(...$arguments))->toThrow(CustomerNotCreatedException::class, 'has no PayRex customer yet.');

    Payrex::assertNothingSent();
})->with([
    ['deletePayrexPaymentMethod', ['pm_1']],
    ['chargeWithPayrex', [15000, 'pm_1']],
]);

it('creates the PayRex customer first when it creates a setup intent or customer session for a model without one', function (string $method, string $path) {
    $fake = Payrex::fake();
    $user = payrexUser(null);

    $user->{$method}();

    $recorded = $fake->recorded();

    expect($recorded)->toHaveCount(2)
        ->and($recorded[0]->is('POST', 'customers'))->toBeTrue()
        ->and($recorded[1]->is('POST', $path))->toBeTrue()
        ->and($recorded[1]['customer_id'])->toBe('cus_xxxxx')
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_xxxxx');
})->with([
    ['createPayrexSetupIntent', 'setup_intents'],
    ['createPayrexCustomerSession', 'customer_sessions'],
]);

it('lists no saved payment methods, without a request, for a model without a PayRex customer', function () {
    Payrex::fake();

    $methods = payrexUser(null)->payrexPaymentMethods();

    expect($methods->data)->toBe([])
        ->and($methods->hasMore)->toBeFalse();

    Payrex::assertNothingSent();
});

it('refuses to create a customer without a name', function () {
    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => '', 'email' => 'juan@example.com']);

    expect(fn () => $user->createAsPayrexCustomer())
        ->toThrow(InvalidArgumentException::class, 'PayRex requires a customer name, and UserWithPayrexCustomer has none. Pass name: or return one from payrexCustomerName().');

    Payrex::assertNothingSent();
});

it('refuses to create a customer without an email', function () {
    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => 'Juan Dela Cruz', 'email' => '']);

    expect(fn () => $user->createAsPayrexCustomer())
        ->toThrow(InvalidArgumentException::class, 'PayRex requires a customer email, and UserWithPayrexCustomer has none. Pass email: or return one from payrexCustomerEmail().');

    Payrex::assertNothingSent();
});

it('creates a customer with a name and email given for a model without them', function () {
    Payrex::fake();
    $user = UserWithPayrexCustomer::create(['name' => '', 'email' => '']);

    $user->createAsPayrexCustomer(name: 'Juan Dela Cruz', email: 'juan@example.com');

    Payrex::assertSent('POST customers', ['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com', 'currency' => 'PHP']);
});

it('finds the model that holds a PayRex customer ID', function () {
    $user = payrexUser('cus_found');
    payrexUser('cus_other');

    expect(UserWithPayrexCustomer::findByPayrexCustomerId('cus_found')?->is($user))->toBeTrue()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId('cus_missing'))->toBeNull()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId(null))->toBeNull()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId(''))->toBeNull();
});

it('finds the model by a custom customer ID column', function () {
    Schema::create('merchants', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('prx_id')->nullable();
        $table->timestamps();
    });

    $merchant = MerchantWithCustomColumn::create(['name' => 'Shop', 'email' => 'shop@example.com', 'prx_id' => 'cus_shop']);

    expect(MerchantWithCustomColumn::findByPayrexCustomerId('cus_shop')?->is($merchant))->toBeTrue();
});

it('cancels the payment intent it created when the saved method is refused', function () {
    $fake = Payrex::fake(['POST payment_intents/*/attach' => PayrexFake::error(400, 'parameter_invalid', 'The payment method cannot be attached.', 'payment_method_id')]);
    $user = payrexUser();

    expect(fn () => $user->chargeWithPayrex(15000, 'pm_gone'))->toThrow(InvalidRequestException::class, 'The payment method cannot be attached.');

    $recorded = $fake->recorded();

    expect($recorded)->toHaveCount(3)
        ->and($recorded[0]->is('POST', 'payment_intents'))->toBeTrue()
        ->and($recorded[1]->is('POST', 'payment_intents/pi_xxxxx/attach'))->toBeTrue()
        ->and($recorded[2]->is('POST', 'payment_intents/pi_xxxxx/cancel'))->toBeTrue();
});

it('rethrows the attach failure when the cancel fails as well', function () {
    Exceptions::fake();

    Payrex::fake([
        'POST payment_intents/*/attach' => PayrexFake::error(400, 'parameter_invalid', 'The payment method cannot be attached.'),
        'POST payment_intents/*/cancel' => PayrexFake::error(400, 'resource_invalid_state', 'The payment intent cannot be canceled.'),
    ]);

    expect(fn () => payrexUser()->chargeWithPayrex(15000, 'pm_gone'))->toThrow(InvalidRequestException::class, 'The payment method cannot be attached.');

    Exceptions::assertReported(fn (InvalidRequestException $exception) => $exception->getMessage() === 'The payment intent cannot be canceled.');
});

it('treats an empty customer ID column as no customer', function () {
    $user = payrexUser('');

    expect($user->payrexCustomerId())->toBeNull()
        ->and($user->hasPayrexCustomerId())->toBeFalse();
});

it('reads a name or email that is a stringable value object', function () {
    $user = new UserWithPayrexCustomer;
    $user->setRawAttributes(['name' => str('Juan Dela Cruz'), 'email' => 123]);

    expect($user->payrexCustomerName())->toBe('Juan Dela Cruz')
        ->and($user->payrexCustomerEmail())->toBeNull();
});

it('returns the customer ID without a request when the model already has a customer', function () {
    Payrex::fake();

    expect(payrexUser('cus_123')->ensurePayrexCustomerId())->toBe('cus_123');

    Payrex::assertNothingSent();
});

it('creates the customer and returns its ID when the model has none', function () {
    $fake = Payrex::fake();
    $user = payrexUser(null);

    expect($user->ensurePayrexCustomerId(metadata: ['plan' => 'pro']))->toBe('cus_xxxxx')
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_xxxxx')
        ->and($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('POST', 'customers'))->toBeTrue()
        ->and($fake->recorded()[0]['metadata'])->toBe(['plan' => 'pro']);
});
