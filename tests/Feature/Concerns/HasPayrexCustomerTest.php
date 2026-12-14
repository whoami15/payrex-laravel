<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\PaymentIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\ChargeUnconfirmedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\RecordedRequest;
use LegionHQ\LaravelPayrex\Tests\Models\MerchantWithCustomColumn;
use LegionHQ\LaravelPayrex\Tests\Models\SoftDeletingUser;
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

/**
 * Answer a request that creates a customer after another request has saved its own customer for the same user.
 *
 * @return array{id: string}
 */
function saveCustomerFromAnotherRequest(UserWithPayrexCustomer $user, string $saved, string $created): array
{
    DB::table('users')->where('id', $user->id)->update(['payrex_customer_id' => $saved]);

    return ['id' => $created];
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
        ->and($recorded[1]->is('POST', 'payment_intents/pi_fake_1/attach'))->toBeTrue()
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
        ->and($recorded[1]['customer_id'])->toBe('cus_fake_1')
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_fake_1');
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
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId('  cus_found  ')?->is($user))->toBeTrue()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId('cus_missing'))->toBeNull()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId(null))->toBeNull()
        ->and(UserWithPayrexCustomer::findByPayrexCustomerId(''))->toBeNull();
});

it('finds a soft-deleted model by its PayRex customer ID', function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());

    $deleted = SoftDeletingUser::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1']);
    $deleted->delete();

    expect(SoftDeletingUser::findByPayrexCustomerId('cus_1')?->is($deleted))->toBeTrue();
});

it('finds the active model when a deleted one has the same PayRex customer ID', function () {
    Schema::table('users', fn (Blueprint $table) => $table->softDeletes());

    SoftDeletingUser::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1'])->delete();
    $active = SoftDeletingUser::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1']);

    expect(SoftDeletingUser::findByPayrexCustomerId('cus_1')?->is($active))->toBeTrue();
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

it('cancels the payment intent it created when PayRex refuses the saved method', function (PayrexApiException $refusal) {
    $fake = Payrex::fake(['POST payment_intents/*/attach' => $refusal]);

    expect(fn () => payrexUser()->chargeWithPayrex(15000, 'pm_gone'))->toThrow($refusal::class, $refusal->getMessage());

    $recorded = $fake->recorded();

    expect($recorded)->toHaveCount(3)
        ->and($recorded[0]->is('POST', 'payment_intents'))->toBeTrue()
        ->and($recorded[1]->is('POST', 'payment_intents/pi_fake_1/attach'))->toBeTrue()
        ->and($recorded[2]->is('POST', 'payment_intents/pi_fake_1/cancel'))->toBeTrue();
})->with([
    'invalid method' => [PayrexFake::error(400, 'parameter_invalid', 'The payment method cannot be attached.', 'payment_method_id')],
    'deleted method' => [PayrexFake::error(404, 'resource_not_found', 'The payment method does not exist.')],
]);

it('rethrows the attach failure when the cancel fails as well', function () {
    Exceptions::fake();

    Payrex::fake([
        'POST payment_intents/*/attach' => PayrexFake::error(400, 'parameter_invalid', 'The payment method cannot be attached.'),
        'POST payment_intents/*/cancel' => PayrexFake::error(400, 'resource_invalid_state', 'The payment intent cannot be canceled.'),
    ]);

    expect(fn () => payrexUser()->chargeWithPayrex(15000, 'pm_gone'))->toThrow(InvalidRequestException::class, 'The payment method cannot be attached.');

    Exceptions::assertReported(fn (InvalidRequestException $exception) => $exception->getMessage() === 'The payment intent cannot be canceled.');
});

it('hands over the payment intent, without canceling it, when PayRex may have charged the customer', function (PayrexException $failure) {
    $fake = Payrex::fake(['POST payment_intents/*/attach' => $failure]);

    expect(fn () => payrexUser()->chargeWithPayrex(15000, 'pm_1'))->toThrow(function (ChargeUnconfirmedException $exception) use ($failure) {
        expect($exception->paymentIntent->id)->toBe('pi_fake_1')
            ->and($exception->getMessage())->toContain('[pi_fake_1]')
            ->and($exception->getPrevious())->toBe($failure);
    });

    expect($fake->recorded())->toHaveCount(2);
    Payrex::assertNotSent('POST payment_intents/*/cancel');
})->with([
    'connection timeout' => [new ApiConnectionException('Timed out')],
    'request timeout' => [PayrexFake::error(408, 'transient', 'Retry later.')],
    'rate limit' => [PayrexFake::error(429, 'transient', 'Retry later.')],
    'server error' => [PayrexFake::error(500, 'internal_system_error', 'Server error')],
    'revoked secret key' => [PayrexFake::error(401, 'auth_invalid', 'Unauthorized')],
]);

it('treats a blank customer ID, name or email as missing', function (string $blank) {
    $user = UserWithPayrexCustomer::create(['name' => $blank, 'email' => $blank, 'payrex_customer_id' => $blank]);

    expect($user->payrexCustomerId())->toBeNull()
        ->and($user->hasPayrexCustomerId())->toBeFalse()
        ->and($user->payrexCustomerName())->toBeNull()
        ->and($user->payrexCustomerEmail())->toBeNull();
})->with(['', '   ']);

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

it('uses the customer another request saved first and deletes the extra one', function (Closure $customerId) {
    $user = payrexUser(null);
    Payrex::fake(['POST customers' => fn (): array => saveCustomerFromAnotherRequest($user, 'cus_first', created: 'cus_extra')]);

    expect($customerId($user))->toBe('cus_first')
        ->and($user->payrexCustomerId())->toBe('cus_first')
        ->and($user->isDirty())->toBeFalse()
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_first');

    Payrex::assertSent('DELETE customers/cus_extra');
})->with([
    'ensurePayrexCustomerId()' => [fn (UserWithPayrexCustomer $user): string => $user->ensurePayrexCustomerId()],
    'createOrGetPayrexCustomer()' => [fn (UserWithPayrexCustomer $user): string => $user->createOrGetPayrexCustomer()->id],
    'createPayrexSetupIntent()' => [fn (UserWithPayrexCustomer $user): ?string => $user->createPayrexSetupIntent()->customerId],
]);

it('refuses to replace the customer another request saved first', function () {
    $user = payrexUser(null);
    Payrex::fake(['POST customers' => fn (): array => saveCustomerFromAnotherRequest($user, 'cus_first', created: 'cus_extra')]);

    expect(fn () => $user->createAsPayrexCustomer())
        ->toThrow(CustomerAlreadyCreatedException::class, 'already has PayRex customer [cus_first]');
});

it('fails instead of using a blank customer ID that another request saved', function () {
    $user = payrexUser(null);
    Payrex::fake(['POST customers' => fn (): array => saveCustomerFromAnotherRequest($user, '  ', created: 'cus_extra')]);

    expect(fn () => $user->ensurePayrexCustomerId())
        ->toThrow(RuntimeException::class, 'Created PayRex customer [cus_extra], but failed to save it on UserWithPayrexCustomer.');

    Payrex::assertSent('DELETE customers/cus_extra');
});

it('reports an extra customer it cannot delete and still uses the saved one', function () {
    Exceptions::fake();
    $user = payrexUser(null);
    Payrex::fake([
        'POST customers' => fn (): array => saveCustomerFromAnotherRequest($user, 'cus_first', created: 'cus_extra'),
        'DELETE customers/*' => PayrexFake::error(500, 'internal_system_error', 'Something went wrong.'),
    ]);

    expect($user->ensurePayrexCustomerId())->toBe('cus_first');

    Exceptions::assertReported(PayrexApiException::class);
});

it('replaces a customer ID that the app cleared on the model', function () {
    Payrex::fake(['POST customers' => ['id' => 'cus_new']]);
    $user = payrexUser('cus_old')->forceFill(['payrex_customer_id' => null]);

    $user->createAsPayrexCustomer();

    expect($user->fresh()->payrex_customer_id)->toBe('cus_new');
});

it('creates the customer and returns its ID when the model has none', function () {
    $fake = Payrex::fake();
    $user = payrexUser(null);

    expect($user->ensurePayrexCustomerId())->toBe('cus_fake_1')
        ->and($user->fresh()->payrex_customer_id)->toBe('cus_fake_1')
        ->and($fake->recorded())->toHaveCount(1)
        ->and($fake->recorded()[0]->is('POST', 'customers'))->toBeTrue();
});

it('reads a customer ID that was not selected, and takes an unselected name or email as missing, in strict mode', function () {
    $userClass = new class extends Model
    {
        use HasPayrexCustomer;

        protected $table = 'users';

        protected $casts = ['name' => 'string', 'email' => 'string'];
    };
    $userId = payrexUser('cus_1')->id;

    Model::shouldBeStrict();

    try {
        $partial = $userClass::query()->select(['id'])->findOrFail($userId);

        expect($partial->payrexCustomerId())->toBe('cus_1')
            ->and($partial->payrexCustomerName())->toBeNull()
            ->and($partial->payrexCustomerEmail())->toBeNull();
    } finally {
        Model::shouldBeStrict(false);
    }
});

it('creates a customer for a new model without a customer ID attribute in strict mode', function () {
    Payrex::fake();

    Model::shouldBeStrict();

    try {
        $user = UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com']);

        expect($user->hasPayrexCustomerId())->toBeFalse()
            ->and($user->createAsPayrexCustomer()->id)->toBe('cus_fake_1')
            ->and($user->payrexCustomerId())->toBe('cus_fake_1');
    } finally {
        Model::shouldBeStrict(false);
    }
});

it('honors withPayrexClient() and tenant-scoped builders even when the model overrides payrexClient()', function () {
    Payrex::fake();

    $overrideModelClass = new class extends Model
    {
        use HasPayrexCustomer;

        protected $table = 'users';

        protected $guarded = [];

        protected function payrexClient(): PayrexClient
        {
            return Payrex::withSecretKey('sk_test_model_default');
        }
    };

    $user = $overrideModelClass::create(['name' => 'Tenant User', 'email' => 'tenant@example.com']);

    Payrex::withSecretKey('sk_test_explicit_tenant')
        ->checkout()
        ->forCustomer($user)
        ->item('Seat', 10000)
        ->successUrl('https://tenant.test/ok')
        ->cancelUrl('https://tenant.test/cancel')
        ->create();

    Payrex::assertSentWithSecretKey('sk_test_explicit_tenant', 'POST customers');
    Payrex::assertSentWithSecretKey('sk_test_explicit_tenant', 'POST checkout_sessions');

    $user->withPayrexClient(
        Payrex::withSecretKey('sk_test_scoped_call'),
        fn ($billable) => $billable->asPayrexCustomer(),
    );

    Payrex::assertSentWithSecretKey('sk_test_scoped_call', 'GET customers/cus_fake_1');

    $user->asPayrexCustomer();
    Payrex::assertSentWithSecretKey('sk_test_model_default', 'GET customers/cus_fake_1');
});

it('uses its own client again after withPayrexClient(), even when the callback fails', function () {
    Payrex::fake();
    $user = payrexUser('cus_1');

    expect(fn () => $user->withPayrexClient(Payrex::withSecretKey('sk_test_tenant'), fn () => throw new RuntimeException('Callback failed.')))
        ->toThrow(RuntimeException::class, 'Callback failed.');

    $user->asPayrexCustomer();

    Payrex::assertSent(fn (RecordedRequest $request): bool => $request->is('GET', 'customers/cus_1') && $request->secretKey() === null);
});

it('refuses to create a customer for a model that is not saved yet', function () {
    (new UserWithPayrexCustomer(['name' => 'Ana', 'email' => 'ana@example.com']))->createAsPayrexCustomer();
})->throws(LogicException::class, 'Save UserWithPayrexCustomer before creating a PayRex customer.');

it('does not save an unsaved model when it deletes its customer', function () {
    Payrex::fake();
    $unsaved = new UserWithPayrexCustomer(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1']);

    $unsaved->deleteAsPayrexCustomer();

    expect($unsaved->payrexCustomerId())->toBeNull()
        ->and(UserWithPayrexCustomer::query()->count())->toBe(0);
});

it('refuses to create a customer for a model loaded without its primary key, before sending anything', function (Closure $create) {
    Payrex::fake();
    UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com']);

    $user = UserWithPayrexCustomer::query()->select(['name', 'email'])->sole();

    expect(fn () => $create($user))
        ->toThrow(LogicException::class, 'Load the primary key [id] of UserWithPayrexCustomer before creating or deleting its PayRex customer.');
    Payrex::assertNothingSent();
})->with([
    'createAsPayrexCustomer()' => fn (UserWithPayrexCustomer $user) => $user->createAsPayrexCustomer(),
    'createOrGetPayrexCustomer()' => fn (UserWithPayrexCustomer $user) => $user->createOrGetPayrexCustomer(),
    'payment intent builder' => fn (UserWithPayrexCustomer $user) => $user->payrexPaymentIntent(10000)->create(),
]);

it('refuses to delete the customer of a model loaded without its primary key, before sending anything', function () {
    Payrex::fake();
    UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1']);

    $user = UserWithPayrexCustomer::query()->select(['payrex_customer_id'])->sole();

    expect(fn () => $user->deleteAsPayrexCustomer())
        ->toThrow(LogicException::class, 'Load the primary key [id] of UserWithPayrexCustomer before creating or deleting its PayRex customer.');
    Payrex::assertNothingSent();
});

it('still reports an existing customer on a model loaded without its primary key', function () {
    Payrex::fake();
    UserWithPayrexCustomer::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1']);

    $user = UserWithPayrexCustomer::query()->select(['payrex_customer_id'])->sole();

    expect(fn () => $user->createAsPayrexCustomer())->toThrow(CustomerAlreadyCreatedException::class);
});

it('supports rolling back the payrex_customer_id migration cleanly', function () {
    Schema::dropIfExists('users');
    Schema::create('users', function ($table): void {
        $table->id();
        $table->string('name');
    });

    /** @var Migration $migration */
    $migration = require __DIR__.'/../../../database/migrations/add_payrex_customer_id_column.php.stub';

    $migration->up();
    expect(Schema::hasColumn('users', 'payrex_customer_id'))->toBeTrue();

    $migration->down();
    expect(Schema::hasColumn('users', 'payrex_customer_id'))->toBeFalse();
});

it('saves only the customer ID, without other unsaved changes or model events', function (Closure $changeCustomer, ?string $customerId) {
    Payrex::fake();
    $updatedEvents = 0;
    UserWithPayrexCustomer::updated(function () use (&$updatedEvents): void {
        $updatedEvents++;
    });

    $user = UserWithPayrexCustomer::create(['name' => 'Saved name', 'email' => 'ana@example.com', 'payrex_customer_id' => $customerId === null ? 'cus_1' : null]);
    $user->name = 'Unsaved name';
    $changeCustomer($user);

    expect($user->isDirty('name'))->toBeTrue()
        ->and($user->fresh()->name)->toBe('Saved name')
        ->and($user->fresh()->payrex_customer_id)->toBe($customerId)
        ->and($updatedEvents)->toBe(0);
})->with([
    'creating' => [fn (UserWithPayrexCustomer $user) => $user->createAsPayrexCustomer(), 'cus_fake_1'],
    'deleting' => [fn (UserWithPayrexCustomer $user) => $user->deleteAsPayrexCustomer(), null],
]);

it('retrieves the customer instead of updating it when the model has no details to sync', function () {
    Payrex::fake();

    $userClass = new class extends Model
    {
        use HasPayrexCustomer;

        protected $table = 'users';

        protected $guarded = [];

        public function payrexCustomerBillingDetails(): BillingDetails
        {
            return BillingDetails::make();
        }
    };

    $customer = $userClass::create(['name' => ' ', 'email' => "\t", 'payrex_customer_id' => 'cus_1'])->syncPayrexCustomerDetails();

    expect($customer->id)->toBe('cus_1');
    Payrex::assertSent('GET customers/cus_1');
    Payrex::assertNotSent('PUT customers/*');
});

it('keeps updated_at on the model equal to the database after storing or clearing the customer ID', function () {
    Payrex::fake();
    $this->travelTo('2026-06-01 10:00:00');
    $user = UserWithPayrexCustomer::create(['name' => 'Juan', 'email' => 'juan@example.com']);

    $this->travelTo('2026-06-01 11:00:00');
    $user->createAsPayrexCustomer();

    expect($user->updated_at->toDateTimeString())->toBe('2026-06-01 11:00:00')
        ->and($user->fresh()->updated_at->toDateTimeString())->toBe('2026-06-01 11:00:00')
        ->and($user->isDirty())->toBeFalse();

    $this->travelTo('2026-06-01 12:00:00');
    $user->deleteAsPayrexCustomer();

    expect($user->updated_at->toDateTimeString())->toBe('2026-06-01 12:00:00')
        ->and($user->fresh()->updated_at->toDateTimeString())->toBe('2026-06-01 12:00:00')
        ->and($user->isDirty())->toBeFalse();
});

it('stores the customer ID on a model without timestamps', function () {
    Payrex::fake();
    Schema::create('shops', function (Blueprint $table) {
        $table->id();
        $table->string('payrex_customer_id')->nullable();
    });

    $shop = new class extends Model
    {
        use HasPayrexCustomer;

        public $timestamps = false;

        protected $table = 'shops';

        protected $guarded = [];
    };
    $shop->save();

    $shop->createAsPayrexCustomer(name: 'Shop', email: 'shop@example.com');

    expect($shop->fresh()->payrexCustomerId())->toBe($shop->payrexCustomerId())
        ->and($shop->payrexCustomerId())->not->toBeNull();
});

it('charges and deletes a saved payment method given as an object', function () {
    Payrex::fake();
    $user = payrexUser('cus_1');
    $paymentMethod = PaymentMethod::from(['id' => 'pm_1', 'type' => 'gcash']);

    $user->chargeWithPayrex(25000, $paymentMethod);
    $user->deletePayrexPaymentMethod($paymentMethod);

    Payrex::assertSent('POST payment_intents', ['payment_methods' => ['gcash']]);
    Payrex::assertSent('POST payment_intents/*/attach', ['payment_method_id' => 'pm_1']);
    Payrex::assertSent('DELETE customers/cus_1/payment_methods/pm_1');
});

it('keeps the payment methods given through params when charging a PaymentMethod object', function () {
    Payrex::fake();

    payrexUser('cus_1')->chargeWithPayrex(5000, PaymentMethod::from(['id' => 'pm_1', 'type' => 'gcash']), params: ['payment_methods' => ['gcash', 'maya']]);

    Payrex::assertSent('POST payment_intents', ['payment_methods' => ['gcash', 'maya']]);
});

it('deletes the new customer when its ID cannot be saved because the row is gone', function () {
    Payrex::fake();
    $user = payrexUser(null);
    UserWithPayrexCustomer::query()->delete();

    expect(fn () => $user->createAsPayrexCustomer())
        ->toThrow(RuntimeException::class, 'Created PayRex customer [cus_fake_1], but failed to save it on UserWithPayrexCustomer.');

    Payrex::assertSent('DELETE customers/cus_fake_1');
});

it('says so when the row is gone before the customer ID can be cleared', function () {
    Payrex::fake();
    $user = payrexUser('cus_1');
    UserWithPayrexCustomer::query()->delete();

    expect(fn () => $user->deleteAsPayrexCustomer())
        ->toThrow(RuntimeException::class, 'Deleted PayRex customer, but failed to clear the customer ID on UserWithPayrexCustomer.');
});

it('sends the billing details of the model when syncing', function () {
    Payrex::fake();

    $model = new class extends Model
    {
        use HasPayrexCustomer;

        protected $table = 'users';

        protected $guarded = [];

        public function payrexCustomerBillingDetails(): array
        {
            return ['phone' => '09170000000'];
        }
    };

    $model::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1'])->syncPayrexCustomerDetails();

    Payrex::assertSentExactly('PUT customers/cus_1', ['name' => 'Ana', 'email' => 'ana@example.com', 'billing_details' => ['phone' => '09170000000']]);
});

it('leaves the billing details in PayRex alone when the model returns none', function () {
    Payrex::fake();

    $model = new class extends Model
    {
        use HasPayrexCustomer;

        protected $table = 'users';

        protected $guarded = [];

        public function payrexCustomerBillingDetails(): array
        {
            return [];
        }
    };

    $model::create(['name' => 'Ana', 'email' => 'ana@example.com', 'payrex_customer_id' => 'cus_1'])->syncPayrexCustomerDetails();

    Payrex::assertSentExactly('PUT customers/cus_1', ['name' => 'Ana', 'email' => 'ana@example.com']);
});

it('finds no model for a blank customer ID, even when a row holds one', function (string $customerId) {
    payrexUser('');

    expect(UserWithPayrexCustomer::findByPayrexCustomerId($customerId))->toBeNull();
})->with(['', '  ']);

it('leaves the model clean after it looks up a customer ID that was not selected', function () {
    $user = payrexUser('cus_1');
    $partial = UserWithPayrexCustomer::query()->select(['id'])->findOrFail($user->id);

    expect($partial->payrexCustomerId())->toBe('cus_1')
        ->and($partial->isDirty())->toBeFalse();
});

it('sends the billing details given when it creates a customer', function () {
    Payrex::fake();

    payrexUser(null)->createAsPayrexCustomer(billingDetails: ['phone' => '0917']);

    Payrex::assertSent('POST customers', ['billing_details' => ['phone' => '0917']]);
});

it('refuses to charge a blank payment method', function () {
    Payrex::fake();

    expect(fn () => payrexUser('cus_1')->chargeWithPayrex(10000, '  '))->toThrow(InvalidArgumentException::class, 'Payment method ID cannot be empty.');
    Payrex::assertNothingSent();
});

it('leaves the customer ID out of a copy of the model', function (string $method) {
    $user = payrexUser('cus_1');

    $copy = $user->{$method}();
    $copy->save();

    expect($copy->fresh()->payrexCustomerId())->toBeNull()
        ->and($copy->name)->toBe($user->name)
        ->and($user->fresh()->payrexCustomerId())->toBe('cus_1');
})->with(['replicate', 'replicateQuietly']);

it('leaves a custom customer ID column out of a copy, next to the attributes the caller excludes', function () {
    $merchant = new MerchantWithCustomColumn(['name' => 'Shop', 'email' => 'shop@example.com', 'prx_id' => 'cus_shop']);

    expect($merchant->replicate(['email'])->getAttributes())->toBe(['name' => 'Shop']);
});
