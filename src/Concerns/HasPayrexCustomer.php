<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Concerns;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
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
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\ChargeUnconfirmedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\InvalidRequestException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LogicException;
use RuntimeException;
use Stringable;

/**
 * Link an Eloquent model to a PayRex customer, saved payment methods, checkouts, and payment intents.
 *
 * @mixin Model
 *
 * @phpstan-import-type PaymentMethodOptionsInput from PaymentMethodOptions
 * @phpstan-import-type BillingDetailsInput from BillingDetails
 */
trait HasPayrexCustomer
{
    protected ?PayrexClient $scopedPayrexClient = null;

    /**
     * Find the model that holds the given PayRex customer ID, such as the customer of a webhook event.
     *
     * A soft-deleted model is found when there is no active one, because a payment can still arrive after an account was deleted.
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
        $query->where($query->qualifyColumn($query->getModel()->payrexCustomerIdColumn()), $trimmed);

        return $query->first() ?? $query->withoutGlobalScope(SoftDeletingScope::class)->first();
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

    public function hasPayrexCustomerId(): bool
    {
        return $this->payrexCustomerId() !== null;
    }

    /**
     * Create a customer in PayRex and store the ID on this model.
     *
     * The name, email and billing details default to payrexCustomerName(),
     * payrexCustomerEmail() and payrexCustomerBillingDetails(). The model must
     * already exist in the database, with its primary key loaded, so a failed
     * local save cannot leave an orphaned customer in PayRex. Updates only the
     * PayRex customer ID column so unrelated dirty attributes are never
     * persisted prematurely. When another request saves a customer for the
     * same model first, that one is kept and the one created here is deleted.
     *
     * @param  BillingDetails|BillingDetailsInput|null  $billingDetails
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

        $this->assertPrimaryKeyLoadedForPayrex();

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

        if (! $this->claimPayrexCustomerId($customer->id)) {
            rescue(fn (): DeletedResource => $this->resolvePayrexClient()->customers()->delete($customer->id));

            throw CustomerAlreadyCreatedException::forModel($this, $this->assertPayrexCustomerId());
        }

        return $customer;
    }

    /**
     * Retrieve this model's PayRex customer, creating it first when the model has none.
     *
     * The arguments are only used when the customer is created.
     *
     * @param  BillingDetails|BillingDetailsInput|null  $billingDetails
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

        try {
            return $this->createAsPayrexCustomer($name, $email, $currency, $billingDetails, $billingStatementPrefix, $nextBillingStatementSequenceNumber, $metadata, $params);
        } catch (CustomerAlreadyCreatedException) {
            return $this->asPayrexCustomer();
        }
    }

    /**
     * Get this model's PayRex customer ID, creating the customer first when the model has none.
     *
     * Unlike createOrGetPayrexCustomer(), this sends no request when the
     * model already has a customer. The arguments are only used when the
     * customer is created.
     *
     * @param  BillingDetails|BillingDetailsInput|null  $billingDetails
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
        try {
            return $this->payrexCustomerId()
                ?? $this->createAsPayrexCustomer($name, $email, $currency, $billingDetails, $billingStatementPrefix, $nextBillingStatementSequenceNumber, $metadata, $params)->id;
        } catch (CustomerAlreadyCreatedException) {
            return $this->assertPayrexCustomerId();
        }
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
     * @param  BillingDetails|BillingDetailsInput|null  $billingDetails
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
        $this->assertPrimaryKeyLoadedForPayrex();

        $deletedResource = $this->resolvePayrexClient()->customers()->delete($this->assertPayrexCustomerId());

        $this->clearPayrexCustomerId();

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
     *
     * @param  int  $amount  In centavos; a float is refused
     */
    public function payrexPaymentIntent(int|float $amount): PaymentIntentBuilder
    {
        return $this->resolvePayrexClient()->paymentIntent($amount)->forCustomer($this);
    }

    /**
     * Create a setup intent that saves a payment method for this model, creating its PayRex customer first when it has none.
     *
     * Creating the customer saves the model's customer ID.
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
     * Creating the customer saves the model's customer ID.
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
     * This creates a payment intent and attaches the saved method to it. When
     * PayRex refuses the method, the intent is canceled and PayRex's error is
     * thrown. After any other failure to attach, such as a timeout, the
     * customer may have been charged: a ChargeUnconfirmedException then
     * carries the payment intent.
     *
     * PayRex only accepts a method whose type the intent allows. The type of a
     * PaymentMethod is used by default; for an ID, pass $paymentMethods.
     *
     * @param  int  $amount  In centavos; a float is refused
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  PaymentMethodOptions|PaymentMethodOptionsInput|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws CustomerNotCreatedException
     * @throws ChargeUnconfirmedException
     * @throws PayrexException
     */
    public function chargeWithPayrex(
        int|float $amount,
        PaymentMethod|string $paymentMethodId,
        ?array $paymentMethods = null,
        ?string $currency = null,
        ?string $description = null,
        ?string $statementDescriptor = null,
        PaymentMethodOptions|array|null $paymentMethodOptions = null,
        ?array $metadata = null,
        array $params = [],
    ): PaymentIntent {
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
            return $paymentIntents->attach($paymentIntent, $resolvedPaymentMethodId);
        } catch (InvalidRequestException|ResourceNotFoundException $exception) {
            rescue(fn (): PaymentIntent => $paymentIntents->cancel($paymentIntent));

            throw $exception;
        } catch (PayrexException $exception) {
            throw new ChargeUnconfirmedException($paymentIntent, $exception);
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
     * @return BillingDetails|BillingDetailsInput|null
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
     * Copy the model without its PayRex customer ID, so the copy never lists or charges the original's saved payment methods.
     *
     * @param  array<int, string>|null  $except
     */
    public function replicate(?array $except = null): static
    {
        return parent::replicate([...($except ?? []), $this->payrexCustomerIdColumn()]);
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
     * Refuse a saved model loaded without its primary key, because its row cannot be updated with the customer ID.
     */
    protected function assertPrimaryKeyLoadedForPayrex(): void
    {
        if (! $this->exists || $this->getKey() !== null) {
            return;
        }

        $model = class_basename($this);

        throw new LogicException("Load the primary key [{$this->getKeyName()}] of {$model} before creating or deleting its PayRex customer.");
    }

    /**
     * Save the ID of a new customer while the column still holds what this model read.
     *
     * Returns false when another request saved its customer first, and gives the model that ID.
     */
    protected function claimPayrexCustomerId(string $customerId): bool
    {
        $column = $this->payrexCustomerIdColumn();
        $row = $this->newQueryWithoutScopes()->whereKey($this->getKey());

        if ($this->updatePayrexCustomerId($row->clone()->where($column, $this->getRawOriginal($column)), $customerId)) {
            return true;
        }

        // Without a lock, a read replica or a MySQL transaction can still answer with the old value
        $savedCustomerId = $row->lockForUpdate()->value($column);

        if (! is_string($savedCustomerId) || trim($savedCustomerId) === '') {
            $model = class_basename($this);

            throw new RuntimeException("Created PayRex customer [{$customerId}], but failed to save it on {$model}.");
        }

        $this->forceFill([$column => $savedCustomerId]);
        $this->syncOriginalAttribute($column);

        return false;
    }

    protected function clearPayrexCustomerId(): void
    {
        if (! $this->exists) {
            $this->forceFill([$this->payrexCustomerIdColumn() => null]);

            return;
        }

        if (! $this->updatePayrexCustomerId($this->newQueryWithoutScopes()->whereKey($this->getKey()), null)) {
            $model = class_basename($this);

            throw new RuntimeException("Deleted PayRex customer, but failed to clear the customer ID on {$model}.");
        }
    }

    /**
     * Update only the PayRex customer ID column without committing unrelated dirty attributes or triggering observer loops.
     *
     * @param  Builder<static>  $row
     */
    protected function updatePayrexCustomerId(Builder $row, ?string $customerId): bool
    {
        $values = [$this->payrexCustomerIdColumn() => $customerId];
        $updatedAtColumn = $this->getUpdatedAtColumn();

        if ($this->usesTimestamps() && $updatedAtColumn !== null) {
            $values[$updatedAtColumn] = $this->freshTimestampString();
        }

        if ($row->update($values) < 1) {
            return false;
        }

        $this->forceFill($values);
        $this->syncOriginalAttributes(array_keys($values));

        return true;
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
