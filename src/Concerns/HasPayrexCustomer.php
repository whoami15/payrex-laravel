<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Concerns;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;
use LegionHQ\LaravelPayrex\Exceptions\CustomerAlreadyCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\CustomerNotCreatedException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use Stringable;

/**
 * Link an Eloquent model to a PayRex customer.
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
    /**
     * Find the model that holds the given PayRex customer ID, such as the customer of a webhook event.
     */
    public static function findByPayrexCustomerId(?string $customerId): ?static
    {
        if ($customerId === null) {
            return null;
        }

        if ($customerId === '') {
            return null;
        }

        $query = static::query();

        return $query->where($query->getModel()->payrexCustomerIdColumn(), $customerId)->first();
    }

    /**
     * Get the PayRex customer ID stored on this model.
     */
    public function payrexCustomerId(): ?string
    {
        $customerId = $this->getAttribute($this->payrexCustomerIdColumn());

        if (! is_string($customerId)) {
            return null;
        }

        return $customerId === '' ? null : $customerId;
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
     * The name and email default to payrexCustomerName() and
     * payrexCustomerEmail(), which read the model's name and email.
     *
     * @param  array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function createAsPayrexCustomer(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        ?array $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        $customerId = $this->payrexCustomerId();

        if ($customerId !== null) {
            throw CustomerAlreadyCreatedException::forModel($this, $customerId);
        }

        $customer = $this->payrexClient()->customers()->create(
            name: $name ?? $this->payrexCustomerName() ?? throw $this->missingPayrexCustomerDetail('name', 'payrexCustomerName'),
            email: $email ?? $this->payrexCustomerEmail() ?? throw $this->missingPayrexCustomerDetail('email', 'payrexCustomerEmail'),
            currency: $currency,
            billingDetails: $billingDetails,
            billingStatementPrefix: $billingStatementPrefix,
            nextBillingStatementSequenceNumber: $nextBillingStatementSequenceNumber,
            metadata: $metadata,
            params: $params,
        );

        $this->forceFill([$this->payrexCustomerIdColumn() => $customer->id])->save();

        return $customer;
    }

    /**
     * Retrieve this model's PayRex customer, creating it first when the model has none.
     *
     * The arguments are only used when the customer is created.
     *
     * @param  array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function createOrGetPayrexCustomer(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        ?array $billingDetails = null,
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
     * @param  array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function ensurePayrexCustomerId(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        ?array $billingDetails = null,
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
     * @throws PayrexException
     */
    public function asPayrexCustomer(): Customer
    {
        return $this->payrexClient()->customers()->retrieve($this->assertPayrexCustomerId());
    }

    /**
     * Update the PayRex customer for this model.
     *
     * @param  array{phone?: string, address?: array{line1?: string, line2?: string, city?: string, state?: string, postal_code?: string, country?: string}}|null  $billingDetails
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function updatePayrexCustomer(
        ?string $name = null,
        ?string $email = null,
        ?string $currency = null,
        ?array $billingDetails = null,
        ?string $billingStatementPrefix = null,
        ?int $nextBillingStatementSequenceNumber = null,
        ?array $metadata = null,
        array $params = [],
    ): Customer {
        return $this->payrexClient()->customers()->update(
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
     * Send this model's name and email to its PayRex customer, such as after the user changes them.
     *
     * They are read with payrexCustomerName() and payrexCustomerEmail(); a
     * value the model does not have is left as it is in PayRex.
     *
     * @throws PayrexException
     */
    public function syncPayrexCustomerDetails(): Customer
    {
        return $this->updatePayrexCustomer(
            name: $this->payrexCustomerName(),
            email: $this->payrexCustomerEmail(),
        );
    }

    /**
     * Delete the PayRex customer and clear the ID on this model.
     *
     * @throws PayrexException
     */
    public function deleteAsPayrexCustomer(): DeletedResource
    {
        $deletedResource = $this->payrexClient()->customers()->delete($this->assertPayrexCustomerId());

        $this->forceFill([$this->payrexCustomerIdColumn() => null])->save();

        return $deletedResource;
    }

    /**
     * Create a setup intent that saves a payment method for this model, creating its PayRex customer first when it has none.
     *
     * Creating the customer saves the model. Two calls that overlap for a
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
        return $this->payrexClient()->setupIntents()->create(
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

        return $this->payrexClient()->customers()->paymentMethods($customerId, $limit, $before, $after, $params);
    }

    /**
     * Delete a payment method saved for this model's PayRex customer.
     *
     * @throws PayrexException
     */
    public function deletePayrexPaymentMethod(string $paymentMethodId): DeletedResource
    {
        return $this->payrexClient()->customers()->deletePaymentMethod($this->assertPayrexCustomerId(), $paymentMethodId);
    }

    /**
     * Create a customer session that lets PayRex.js manage this model's saved payment methods, creating its PayRex customer first when it has none.
     *
     * Creating the customer saves the model. Two calls that overlap for a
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
        ?string $paymentIntentId = null,
        ?array $components = null,
        array $params = [],
    ): CustomerSession {
        return $this->payrexClient()->customerSessions()->create(
            customerId: $this->ensurePayrexCustomerId(),
            paymentIntentId: $paymentIntentId,
            components: $components,
            params: $params,
        );
    }

    /**
     * Charge a saved payment method without the customer present.
     *
     * The returned payment intent is usually still processing; listen for
     * PaymentIntentSucceeded for the final state. When PayRex refuses the
     * saved method, the payment intent created for the charge is canceled
     * before the exception is rethrown, so a failed charge leaves no open
     * intent behind.
     *
     * @param  array<int, PaymentMethodType|string>|null  $paymentMethods
     * @param  array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<string>, allowed_funding?: array<string>}, bdo_installment?: array{installment_types?: array<InstallmentType|string>, payment_terms?: array<int>}}|null  $paymentMethodOptions
     * @param  array<string, scalar>|null  $metadata
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function chargeWithPayrex(
        int $amount,
        string $paymentMethodId,
        ?array $paymentMethods = null,
        ?string $currency = null,
        ?string $description = null,
        ?string $statementDescriptor = null,
        ?array $paymentMethodOptions = null,
        ?array $metadata = null,
        array $params = [],
    ): PaymentIntent {
        $paymentIntents = $this->payrexClient()->paymentIntents();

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
            return $paymentIntents->attach($paymentIntent->id, $paymentMethodId);
        } catch (PayrexException $exception) {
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
     * Get the column name for the PayRex customer ID. Defaults to "payrex_customer_id".
     *
     * Override this method if your migration uses a different column name.
     */
    public function payrexCustomerIdColumn(): string
    {
        return 'payrex_customer_id';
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
     * Read a model attribute as a string, or null when it holds no text.
     */
    protected function payrexStringAttribute(string $key): ?string
    {
        $value = $this->getAttribute($key);

        $value = match (true) {
            is_string($value) => $value,
            $value instanceof Stringable => (string) $value,
            default => null,
        };

        return $value === '' ? null : $value;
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
     */
    protected function assertPayrexCustomerId(): string
    {
        return $this->payrexCustomerId()
            ?? throw CustomerNotCreatedException::forModel($this);
    }
}
