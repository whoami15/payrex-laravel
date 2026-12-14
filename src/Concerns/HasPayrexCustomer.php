<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Builders\CheckoutBuilder;
use LegionHQ\LaravelPayrex\Builders\PaymentIntentBuilder;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LogicException;
use RuntimeException;
use Stringable;

/**
 * Link an Eloquent model to a PayRex customer, saved payment methods, checkouts, and payment intents.
 *
 * Nothing stops two simultaneous calls for the same model from each
 * creating a customer: the ID saved last wins and the other customer is
 * left unused in PayRex. Where two requests can create the customer at
 * once, hold a lock around the call, for example with Cache::lock(), and
 * reload the model with refresh() inside it: without that, the request
 * that waited still sees no customer and creates a second one.
 *
 * @mixin Model
 */
trait HasPayrexCustomer
{
    protected ?PayrexClient $scopedPayrexClient = null;

    /**
     * Find the model that holds the given PayRex customer ID, such as the customer of a webhook event.
     */
    public static function findByPayrexCustomerId(?string $customerId): ?static
    {
        if ($customerId === null) {
            return null;
        }

        $trimmed = trim($customerId);

        if ($trimmed === '') {
            return null;
        }

        $query = static::query();

        return $query->where($query->qualifyColumn($query->getModel()->payrexCustomerIdColumn()), $trimmed)->first();
    }

    /**
     * Get the PayRex customer ID stored on this model.
     *
     * When a persisted model was loaded with a partial select() omitting the
     * PayRex customer ID column, reads that single column from the database
     * once so downstream helpers never create a duplicate PayRex customer.
     */
    public function payrexCustomerId(): ?string
    {
        $column = $this->payrexCustomerIdColumn();

        if (
            $this->exists
            && $this->getKey() !== null
            && ! array_key_exists($column, $this->attributes)
            && ! $this->hasGetMutator($column)
            && ! $this->hasAttributeGetMutator($column)
        ) {
            $loaded = $this->newQueryWithoutScopes()
                ->whereKey($this->getKey())
                ->value($column);

            $this->forceFill([$column => $loaded]);
            $this->syncOriginalAttribute($column);
        }

        return $this->payrexStringAttribute($column);
    }

    /**
     * Determine if the model has a PayRex customer ID.
     */
    public function hasPayrexCustomerId(): bool
    {
        return $this->payrexCustomerId() !== null;
    }

    /**
     * Create a customer in PayRex and store the ID on this model.
     *
     * The name, email and billing details default to payrexCustomerName(),
     * payrexCustomerEmail() and payrexCustomerBillingDetails(). The model must
     * already exist in the database so a failed local save cannot leave an
     * orphaned customer in PayRex. Updates only the PayRex customer ID column
     * so unrelated dirty attributes are never persisted prematurely.
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws CustomerAlreadyCreatedException
     * @throws PayrexException
     */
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
        if (! $this->exists) {
            $model = class_basename($this);

            throw new LogicException("Save {$model} before creating a PayRex customer.");
        }

        $customerId = $this->payrexCustomerId();

        if ($customerId !== null) {
            throw CustomerAlreadyCreatedException::forModel($this, $customerId);
        }

        $resolvedName = $this->normalizeCustomerText($name) ?? $this->normalizeCustomerText($this->payrexCustomerName());
        $resolvedEmail = $this->normalizeCustomerText($email) ?? $this->normalizeCustomerText($this->payrexCustomerEmail());

        $customer = $this->resolvePayrexClient()->customers()->create(
            name: $resolvedName ?? throw $this->missingPayrexCustomerDetail('name', 'payrexCustomerName'),
            email: $resolvedEmail ?? throw $this->missingPayrexCustomerDetail('email', 'payrexCustomerEmail'),
            currency: $currency,
            billingDetails: $billingDetails ?? $this->payrexCustomerBillingDetails(),
            billingStatementPrefix: $billingStatementPrefix,
            nextBillingStatementSequenceNumber: $nextBillingStatementSequenceNumber,
            metadata: $metadata,
            params: $params,
        );

        $this->persistPayrexCustomerId($customer->id);

        return $customer;
    }

    /**
     * Retrieve this model's PayRex customer, creating it first when the model has none.
     *
     * The arguments are only used when the customer is created.
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function createOrGetPayrexCustomer(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        BillingDetails|array|null $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        if ($this->hasPayrexCustomerId()) {
            return $this->asPayrexCustomer();
        }

        return $this->createAsPayrexCustomer($name, $email, $currency, $billingDetails, $billingStatementPrefix, $nextBillingStatementSequenceNumber, $metadata, $params);
    }

    /**
     * Get this model's PayRex customer ID, creating the customer first when the model has none.
     *
     * Unlike createOrGetPayrexCustomer(), this sends no request when the
     * model already has a customer. The arguments are only used when the
     * customer is created.
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function ensurePayrexCustomerId(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        BillingDetails|array|null $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): string {
        return $this->payrexCustomerId()
            ?? $this->createAsPayrexCustomer($name, $email, $currency, $billingDetails, $billingStatementPrefix, $nextBillingStatementSequenceNumber, $metadata, $params)->id;
    }

    /**
     * Retrieve the PayRex customer for this model.
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function asPayrexCustomer(): Customer
    {
        return $this->resolvePayrexClient()->customers()->retrieve($this->assertPayrexCustomerId());
    }

    /**
     * Update the PayRex customer for this model.
     *
     * @param  BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function updatePayrexCustomer(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        BillingDetails|array|null $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        return $this->resolvePayrexClient()->customers()->update(
            $this->assertPayrexCustomerId(),
            name: $name,
            email: $email,
            currency: $currency,
            billingDetails: $billingDetails,
            billingStatementPrefix: $billingStatementPrefix,
            nextBillingStatementSequenceNumber: $nextBillingStatementSequenceNumber,
            metadata: $metadata,
            params: $params,
        );
    }

    /**
     * Send this model's name, email and billing details to its PayRex customer, such as after the user changes them.
     *
     * They are read with payrexCustomerName(), payrexCustomerEmail() and
     * payrexCustomerBillingDetails(); a value the model does not have is left
     * as it is in PayRex.
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function syncPayrexCustomerDetails(): Customer
    {
        $name = $this->normalizeCustomerText($this->payrexCustomerName());
        $email = $this->normalizeCustomerText($this->payrexCustomerEmail());
        $billingDetails = $this->payrexCustomerBillingDetails();

        if ($billingDetails instanceof BillingDetails && $billingDetails->toArray() === []) {
            $billingDetails = null;
        } elseif ($billingDetails === []) {
            $billingDetails = null;
        }

        if ($name === null && $email === null && $billingDetails === null) {
            return $this->asPayrexCustomer();
        }

        return $this->updatePayrexCustomer(
            name: $name,
            email: $email,
            billingDetails: $billingDetails,
        );
    }

    /**
     * Delete the PayRex customer and clear the ID on this model.
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function deleteAsPayrexCustomer(): DeletedResource
    {
        $deletedResource = $this->resolvePayrexClient()->customers()->delete($this->assertPayrexCustomerId());

        $this->persistPayrexCustomerId(null);

        return $deletedResource;
    }

    /**
     * Start a fluent checkout session builder pre-linked to this model's PayRex customer.
     *
     * If the model has no PayRex customer ID yet, one is created when create() runs.
     */
    public function payrexCheckout(): CheckoutBuilder
    {
        return $this->resolvePayrexClient()->checkout()->forCustomer($this);
    }

    /**
     * Start a fluent payment intent builder (amount in centavos) pre-linked to this model's PayRex customer.
     *
     * If the model has no PayRex customer ID yet, one is created when create() runs.
     */
    public function payrexPaymentIntent(int $amount): PaymentIntentBuilder
    {
        return $this->resolvePayrexClient()->paymentIntent($amount)->forCustomer($this);
    }

    /**
     * Create a setup intent that saves a payment method for this model, creating its PayRex customer first when it has none.
     *
     * Creating the customer saves the model's customer ID. Two calls that overlap for a
     * model without a customer each create one, and the model keeps the ID
     * saved last; when the browser starts several such calls at once, call
     * ensurePayrexCustomerId() before, such as when the page loads.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function createPayrexSetupIntent(
        ?array $paymentMethods = null,
        SetupIntentUsage|string|null $usage = null,
        ?string $description = null,
        ?array $metadata = null,
        array $params = [],
    ): SetupIntent {
        return $this->resolvePayrexClient()->setupIntents()->create(
            customerId: $this->ensurePayrexCustomerId(),
            paymentMethods: $paymentMethods,
            usage: $usage,
            description: $description,
            metadata: $metadata,
            params: $params,
        );
    }

    /**
     * List the payment methods saved for this model; a model without a PayRex customer has none, and no request is sent.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<PaymentMethod>
     *
     * @throws PayrexException
     */
    public function payrexPaymentMethods(
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        array $params = [],
    ): PayrexCollection {
        $customerId = $this->payrexCustomerId();

        if ($customerId === null) {
            return new PayrexCollection(['resource' => 'list', 'data' => [], 'has_more' => false], PaymentMethod::class);
        }

        return $this->resolvePayrexClient()->customers()->paymentMethods($customerId, $limit, $before, $after, $params);
    }

    /**
     * Delete a payment method saved for this model's PayRex customer.
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function deletePayrexPaymentMethod(PaymentMethod|string $paymentMethodId): DeletedResource
    {
        return $this->resolvePayrexClient()->customers()->deletePaymentMethod($this->assertPayrexCustomerId(), $paymentMethodId);
    }

    /**
     * Create a customer session that lets PayRex.js manage this model's saved payment methods, creating its PayRex customer first when it has none.
     *
     * Creating the customer saves the model's customer ID. Two calls that overlap for a
     * model without a customer each create one, and the model keeps the ID
     * saved last; when the browser starts several such calls at once, call
     * ensurePayrexCustomerId() before, such as when the page loads.
     *
     * @param  array{payment_element?: array{payment_method_save?: 'enabled'|'disabled', payment_method_remove?: 'enabled'|'disabled', payment_method_redisplay?: 'enabled'|'disabled'}}|null  $components
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function createPayrexCustomerSession(
        PaymentIntent|string|null $paymentIntentId = null,
        ?array $components = null,
        array $params = [],
    ): CustomerSession {
        return $this->resolvePayrexClient()->customerSessions()->create(
            customerId: $this->ensurePayrexCustomerId(),
            paymentIntentId: $paymentIntentId,
            components: $components,
            params: $params,
        );
    }

    /**
     * Charge a saved payment method without the customer present.
     *
     * Pass a saved PaymentMethod DTO or its ID string. When a PaymentMethod
     * DTO is given and $paymentMethods is omitted (and not supplied in $params),
     * its type is automatically forwarded so PayRex accepts the attach. When
     * PayRex rejects the attach with an InvalidRequestException (400/422), the
     * created payment intent is canceled before rethrowing; authentication,
     * timeout, rate-limit, and server errors leave the intent untouched so an
     * in-flight charge is never aborted.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  PaymentMethodOptions|array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws CustomerNotCreatedException
     * @throws PayrexException
     */
    public function chargeWithPayrex(
        int $amount,
        PaymentMethod|string $paymentMethodId,
        ?array $paymentMethods = null,
        ?string $currency = null,
        ?string $description = null,
        ?string $statementDescriptor = null,
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
        ?array $metadata = null,
        array $params = [],
    ): PaymentIntent {
        if ($amount <= 0) {
            throw new InvalidArgumentException("Charge amount must be greater than 0; {$amount} given.");
        }

        $resolvedPaymentMethodId = $paymentMethodId instanceof PaymentMethod ? $paymentMethodId->id : $paymentMethodId;

        if (trim($resolvedPaymentMethodId) === '') {
            throw new InvalidArgumentException('Payment method ID cannot be empty.');
        }

        if (
            $paymentMethods === null
            && ! isset($params['payment_methods'])
            && $paymentMethodId instanceof PaymentMethod
            && $paymentMethodId->type !== null
        ) {
            $paymentMethods = [$paymentMethodId->type];
        }

        $paymentIntents = $this->resolvePayrexClient()->paymentIntents();

        $paymentIntent = $paymentIntents->create(
            amount: $amount,
            paymentMethods: $paymentMethods,
            currency: $currency,
            description: $description,
            statementDescriptor: $statementDescriptor,
            customerId: $this->assertPayrexCustomerId(),
            paymentMethodOptions: $paymentMethodOptions,
            metadata: $metadata,
            params: $params,
        );

        try {
            return $paymentIntents->attach($paymentIntent->id, $resolvedPaymentMethodId);
        } catch (InvalidRequestException $exception) {
            rescue(fn (): PaymentIntent => $paymentIntents->cancel($paymentIntent->id));

            throw $exception;
        }
    }

    /**
     * Get the customer's name for PayRex. Defaults to the model's "name" attribute.
     *
     * Override this method if your model uses a different column for the customer name.
     */
    public function payrexCustomerName(): ?string
    {
        return $this->payrexStringAttribute('name');
    }

    /**
     * Get the customer's email for PayRex. Defaults to the model's "email" attribute.
     *
     * Override this method if your model uses a different column for the customer email.
     */
    public function payrexCustomerEmail(): ?string
    {
        return $this->payrexStringAttribute('email');
    }

    /**
     * Get optional billing details (phone and address) for PayRex customer creation and sync.
     *
     * Override this method if your model stores customer billing address or phone details.
     *
     * @return BillingDetails|array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null
     */
    public function payrexCustomerBillingDetails(): BillingDetails|array|null
    {
        return null;
    }

    /**
     * Get the column name for the PayRex customer ID. Defaults to "payrex_customer_id".
     *
     * Override this method if your migration uses a different column name.
     */
    public function payrexCustomerIdColumn(): string
    {
        return 'payrex_customer_id';
    }

    /**
     * Execute a callback using a temporary PayRex client instance (for example a tenant client).
     *
     * @template TReturn
     *
     * @param  Closure(static): TReturn  $callback
     * @return TReturn
     */
    public function withPayrexClient(PayrexClient $client, Closure $callback): mixed
    {
        $previous = $this->scopedPayrexClient;
        $this->scopedPayrexClient = $client;

        try {
            return $callback($this);
        } finally {
            $this->scopedPayrexClient = $previous;
        }
    }

    /**
     * Persist only the PayRex customer ID column without committing unrelated dirty attributes or triggering observer loops.
     */
    protected function persistPayrexCustomerId(?string $customerId): void
    {
        $column = $this->payrexCustomerIdColumn();

        if (! $this->exists) {
            $this->forceFill([$column => $customerId]);

            return;
        }

        if ($this->getKey() === null) {
            if (! $this->forceFill([$column => $customerId])->save()) {
                throw $this->failedToPersistPayrexCustomerId($customerId);
            }

            return;
        }

        $updated = $this->newQueryWithoutScopes()
            ->whereKey($this->getKey())
            ->update([$column => $customerId]);

        if ($updated < 1) {
            throw $this->failedToPersistPayrexCustomerId($customerId);
        }

        $this->forceFill([$column => $customerId]);
        $this->syncOriginalAttribute($column);
    }

    /**
     * Build the exception thrown when persisting the PayRex customer ID column fails.
     */
    protected function failedToPersistPayrexCustomerId(?string $customerId): RuntimeException
    {
        $model = class_basename($this);

        if ($customerId === null) {
            return new RuntimeException("Deleted PayRex customer, but failed to clear the customer ID on {$model}.");
        }

        return new RuntimeException("Created PayRex customer [{$customerId}], but failed to save it on {$model}.");
    }

    /**
     * Resolve the active PayRex client, preferring any scoped client from withPayrexClient() over payrexClient().
     */
    protected function resolvePayrexClient(): PayrexClient
    {
        return $this->scopedPayrexClient ?? $this->payrexClient();
    }

    /**
     * Get the PayRex client instance.
     *
     * Override this method to customize the client instance used by this model.
     */
    protected function payrexClient(): PayrexClient
    {
        return app(PayrexClient::class);
    }

    /**
     * Read a model attribute as a string, or null when absent or blank, safely under Model::shouldBeStrict(true).
     */
    protected function payrexStringAttribute(string $key): ?string
    {
        if (
            ! array_key_exists($key, $this->attributes)
            && ! $this->hasGetMutator($key)
            && ! $this->hasAttributeGetMutator($key)
        ) {
            return null;
        }

        $value = $this->getAttribute($key);

        $text = match (true) {
            is_string($value) => $value,
            $value instanceof Stringable => (string) $value,
            default => null,
        };

        return $this->normalizeCustomerText($text);
    }

    /**
     * Normalize a customer text value, returning null for null or whitespace-only strings.
     */
    protected function normalizeCustomerText(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : $value;
    }

    /**
     * Create the exception for a customer detail PayRex requires that neither the caller nor the model gave.
     */
    protected function missingPayrexCustomerDetail(string $detail, string $method): InvalidArgumentException
    {
        $model = class_basename($this);

        return new InvalidArgumentException("PayRex requires a customer {$detail}, and {$model} has none. Pass {$detail}: or return one from {$method}().");
    }

    /**
     * Assert and return the PayRex customer ID, or throw if missing.
     *
     * @throws CustomerNotCreatedException
     */
    protected function assertPayrexCustomerId(): string
    {
        return $this->payrexCustomerId()
            ?? throw CustomerNotCreatedException::forModel($this);
    }
}
