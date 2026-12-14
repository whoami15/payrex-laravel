<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Dumpable;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use LegionHQ\LaravelPayrex\Support\NestedArray;

/**
 * Collects the parameters of a payment. Each method sets one PayRex parameter, and the last call wins.
 *
 * @phpstan-import-type PaymentMethodOptionsInput from PaymentMethodOptions
 */
abstract class PaymentBuilder
{
    use Conditionable;
    use Dumpable;

    protected Model|string|null $customer = null;

    /** @var array<string, mixed> */
    protected array $params = [];

    public function __construct(
        protected readonly PayrexClient $client,
    ) {}

    /**
     * Set who pays: a PayRex customer, its ID, or a model that uses HasPayrexCustomer.
     *
     * A model without a PayRex customer gets one when the payment is created, not before.
     */
    public function forCustomer(Customer|Model|string $customer): static
    {
        if ($customer instanceof Model && ! method_exists($customer, 'ensurePayrexCustomerId')) {
            throw new InvalidArgumentException(sprintf(
                'Model [%s] must use the HasPayrexCustomer trait to be passed to forCustomer().',
                $customer::class,
            ));
        }

        if (is_string($customer) && trim($customer) === '') {
            throw new InvalidArgumentException('Customer ID cannot be empty.');
        }

        $this->customer = $customer instanceof Customer ? $customer->id : $customer;

        return $this;
    }

    /**
     * @param  iterable<int, PaymentMethodType|string>  $paymentMethods
     */
    public function paymentMethods(iterable $paymentMethods): static
    {
        return $this->withParam('payment_methods', iterator_to_array($paymentMethods, false));
    }

    /**
     * Use this currency instead of the configured one.
     */
    public function currency(string $currency): static
    {
        return $this->withParam('currency', $currency);
    }

    public function description(string $description): static
    {
        return $this->withParam('description', $description);
    }

    /**
     * Set the text on the customer's bank or wallet statement.
     */
    public function statementDescriptor(string $descriptor): static
    {
        return $this->withParam('statement_descriptor', $descriptor);
    }

    /**
     * Add payment method options, keeping the ones set before.
     *
     * @param  PaymentMethodOptions|PaymentMethodOptionsInput  $options
     */
    public function paymentMethodOptions(PaymentMethodOptions|array $options): static
    {
        $current = $this->params['payment_method_options'] ?? [];

        return $this->withParam('payment_method_options', NestedArray::merge(
            $current instanceof PaymentMethodOptions ? $current->toArray() : (array) $current,
            $options instanceof PaymentMethodOptions ? $options->toArray() : $options,
        ));
    }

    /**
     * Only hold a card payment, to capture or cancel it later.
     */
    public function manualCapture(): static
    {
        return $this->paymentMethodOptions(['card' => ['capture_type' => CaptureType::Manual]]);
    }

    /**
     * Accept only cards whose number starts with one of these BINs.
     *
     * @param  array<int, string>  $bins
     */
    public function allowedBins(array $bins): static
    {
        return $this->paymentMethodOptions(['card' => ['allowed_bins' => array_values($bins)]]);
    }

    /**
     * Accept only cards of these funding types, such as "credit" or "debit".
     *
     * @param  array<int, string>  $funding
     */
    public function allowedFunding(array $funding): static
    {
        return $this->paymentMethodOptions(['card' => ['allowed_funding' => array_values($funding)]]);
    }

    /**
     * Limit the BDO installment plans the customer can choose.
     *
     * @param  array<int, InstallmentType|string>|null  $installmentTypes
     * @param  array<int, int|string>|null  $paymentTerms  In months
     */
    public function bdoInstallment(?array $installmentTypes = null, ?array $paymentTerms = null): static
    {
        if ($installmentTypes !== null) {
            $this->paymentMethodOptions(['bdo_installment' => ['installment_types' => array_values($installmentTypes)]]);
        }

        if ($paymentTerms !== null) {
            $this->paymentMethodOptions(['bdo_installment' => ['payment_terms' => array_values($paymentTerms)]]);
        }

        return $this;
    }

    /**
     * Add metadata, keeping the entries set before.
     *
     * @param  array<string, scalar>  $metadata
     */
    public function metadata(array $metadata): static
    {
        return $this->withParam('metadata', array_replace((array) ($this->params['metadata'] ?? []), $metadata));
    }

    public function withMetadata(string $key, bool|float|int|string $value): static
    {
        return $this->metadata([$key => $value]);
    }

    /**
     * Set a parameter PayRex accepts that has no method here yet.
     */
    public function withParam(string $key, mixed $value): static
    {
        $this->params[$key] = $value;

        return $this;
    }

    /**
     * Get the parameters to send, without sending a request. The ID of a customer that does not exist yet is missing.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $customerId = $this->customer instanceof Model
            ? $this->customer->payrexCustomerId() // @phpstan-ignore method.notFound (validated in forCustomer())
            : $this->customer;

        return $customerId === null ? $this->parameters() : [...$this->parameters(), 'customer_id' => $customerId];
    }

    /**
     * Get every parameter except the customer.
     *
     * @return array<string, mixed>
     */
    abstract protected function parameters(): array;

    /**
     * Get the customer's ID, creating a model's customer with this builder's client when it has none.
     *
     * @throws PayrexException
     */
    protected function resolveCustomerId(): ?string
    {
        if (! $this->customer instanceof Model) {
            return $this->customer;
        }

        $currency = $this->params['currency'] ?? null;

        /** @var string $customerId */
        $customerId = $this->customer->withPayrexClient( // @phpstan-ignore method.notFound (validated in forCustomer())
            $this->client,
            fn (Model $billable): mixed => $billable->ensurePayrexCustomerId(currency: $currency), // @phpstan-ignore method.notFound (validated in forCustomer())
        );

        return $customerId;
    }
}
