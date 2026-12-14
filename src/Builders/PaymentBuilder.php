<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Builders;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Traits\Conditionable;
use Illuminate\Support\Traits\Dumpable;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\DataObject;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;
use Stringable;

/**
 * Shared base for fluent PayRex payment builders (CheckoutBuilder and PaymentIntentBuilder).
 */
abstract class PaymentBuilder
{
    use Conditionable;
    use Dumpable;

    protected Customer|Model|string|null $customer = null;

    /** @var array<int, PaymentMethodType|string>|null */
    protected ?array $paymentMethods = null;

    protected ?string $currency = null;

    protected ?string $description = null;

    protected ?string $statementDescriptor = null;

    /** @var array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}|null */
    protected ?array $paymentMethodOptions = null;

    /** @var array<string, scalar> */
    protected array $metadata = [];

    /** @var array<string, mixed> */
    protected array $params = [];

    /**
     * Create a new fluent payment builder backed by the given PayRex client.
     */
    public function __construct(
        protected readonly PayrexClient $client,
    ) {}

    /**
     * Get the current builder state as a PayRex payload array without sending any API requests.
     *
     * @return array<string, mixed>
     */
    abstract public function toArray(): array;

    /**
     * Attach a PayRex customer ID, Customer DTO, or billable model using HasPayrexCustomer.
     *
     * When a billable model without a PayRex customer ID is passed, customer
     * creation is deferred until creation runs and uses this builder's client
     * transport so multi-tenant secret keys and model overrides are respected.
     */
    public function forCustomer(Customer|Model|string $customer): static
    {
        if (is_string($customer) && trim($customer) === '') {
            throw new InvalidArgumentException('Customer ID cannot be empty.');
        }

        if ($customer instanceof Model && ! method_exists($customer, 'ensurePayrexCustomerId')) {
            throw new InvalidArgumentException(sprintf(
                'Model [%s] must use the HasPayrexCustomer trait to be passed to forCustomer().',
                $customer::class,
            ));
        }

        $this->customer = $customer;

        return $this;
    }

    /**
     * Set the allowed payment methods (accepts an array or any iterable such as a Collection).
     *
     * @param  iterable<int, PaymentMethodType|string>  $paymentMethods
     */
    public function paymentMethods(iterable $paymentMethods): static
    {
        $methods = [];

        foreach ($paymentMethods as $method) {
            $methods[] = $method;
        }

        $this->paymentMethods = $methods;

        return $this;
    }

    /**
     * Set the currency (defaults to the configured currency).
     */
    public function currency(string $currency): static
    {
        $this->currency = $currency;

        return $this;
    }

    /**
     * Set the payment description.
     */
    public function description(string $description): static
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Set the statement descriptor shown on the customer's bank or wallet statement.
     */
    public function statementDescriptor(string $descriptor): static
    {
        $this->statementDescriptor = $descriptor;

        return $this;
    }

    /**
     * Merge payment method options onto this payment resource.
     *
     * @param  PaymentMethodOptions|array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}  $options
     */
    public function paymentMethodOptions(PaymentMethodOptions|array $options): static
    {
        $incoming = $options instanceof PaymentMethodOptions ? $options->toArray() : $options;

        /** @var array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}} $merged */
        $merged = self::mergeOptionTrees($this->paymentMethodOptions ?? [], $incoming);
        $this->paymentMethodOptions = $merged;

        return $this;
    }

    /**
     * Set the card capture type (automatic or manual).
     */
    public function cardCaptureType(CaptureType|string $captureType): static
    {
        return $this->paymentMethodOptions(['card' => ['capture_type' => $captureType]]);
    }

    /**
     * Configure card payments to hold funds for manual capture.
     */
    public function manualCapture(): static
    {
        return $this->cardCaptureType(CaptureType::Manual);
    }

    /**
     * Configure card payments to capture funds automatically.
     */
    public function automaticCapture(): static
    {
        return $this->cardCaptureType(CaptureType::Automatic);
    }

    /**
     * Restrict card payments to specific BIN prefixes.
     *
     * @param  array<int, string>  $bins
     */
    public function allowedBins(array $bins): static
    {
        return $this->paymentMethodOptions(['card' => ['allowed_bins' => array_values($bins)]]);
    }

    /**
     * Restrict card payments to specific funding types (for example "credit", "debit").
     *
     * @param  array<int, string>  $funding
     */
    public function allowedFunding(array $funding): static
    {
        return $this->paymentMethodOptions(['card' => ['allowed_funding' => array_values($funding)]]);
    }

    /**
     * Configure BDO Installment options.
     *
     * @param  array<int, InstallmentType|string>  $installmentTypes
     * @param  array<int, int|string>  $paymentTerms
     */
    public function bdoInstallment(array $installmentTypes = [], array $paymentTerms = []): static
    {
        $options = [];

        if ($installmentTypes !== []) {
            $options['installment_types'] = array_values($installmentTypes);
        }

        if ($paymentTerms !== []) {
            $options['payment_terms'] = array_values($paymentTerms);
        }

        if ($options === []) {
            return $this;
        }

        return $this->paymentMethodOptions(['bdo_installment' => $options]);
    }

    /**
     * Merge metadata key-value pairs onto this resource.
     *
     * @param  array<string, scalar>  $metadata
     */
    public function metadata(array $metadata): static
    {
        $this->metadata = [...$this->metadata, ...$metadata];

        return $this;
    }

    /**
     * Add a single metadata entry to this resource.
     */
    public function withMetadata(string $key, bool|float|int|string $value): static
    {
        $this->metadata[$key] = $value;

        return $this;
    }

    /**
     * Add a single extra PayRex parameter that does not have a dedicated builder method yet.
     */
    public function withParam(string $key, mixed $value): static
    {
        $this->params[$key] = $value;

        return $this;
    }

    /**
     * Merge extra PayRex parameters that do not have a dedicated builder method yet.
     *
     * @param  array<string, mixed>  $params
     */
    public function withParams(array $params): static
    {
        $this->params = array_replace($this->params, $params);

        return $this;
    }

    /**
     * Expose only the builder payload in debug output so underlying transport secrets are never dumped.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return $this->toArray();
    }

    /**
     * Get the currently known customer ID for array inspection without triggering API requests.
     */
    protected function customerIdForArray(): ?string
    {
        return match (true) {
            $this->customer instanceof Customer => $this->customer->id,
            $this->customer instanceof Model && method_exists($this->customer, 'payrexCustomerId') => is_string($id = $this->customer->payrexCustomerId()) ? $id : null,
            is_string($this->customer) => $this->customer,
            default => null,
        };
    }

    /**
     * Resolve the PayRex customer ID, creating the customer through this builder's client when needed.
     *
     * @throws PayrexException
     */
    protected function resolveCustomerId(): ?string
    {
        if ($this->customer === null) {
            return null;
        }

        if ($this->customer instanceof Customer) {
            return $this->customer->id;
        }

        if (is_string($this->customer)) {
            return $this->customer;
        }

        $model = $this->customer;
        $currency = $this->currency ?? (is_string($this->params['currency'] ?? null) ? $this->params['currency'] : null);

        if (method_exists($model, 'withPayrexClient')) {
            /** @var string $customerId */
            $customerId = $model->withPayrexClient(
                $this->client,
                fn (Model $billable): mixed => $billable->ensurePayrexCustomerId(currency: $currency), // @phpstan-ignore method.notFound (validated in forCustomer())
            );

            return $customerId;
        }

        /** @var string $customerId */
        $customerId = $model->ensurePayrexCustomerId(currency: $currency); // @phpstan-ignore method.notFound (validated in forCustomer())

        return $customerId;
    }

    /**
     * Merge any raw payment_method_options from $params with fluent paymentMethodOptions (fluent keys win).
     *
     * @return array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}}|null
     */
    protected function resolvedPaymentMethodOptions(): ?array
    {
        $fromParams = $this->params['payment_method_options'] ?? null;

        if ($fromParams instanceof DataObject) {
            $fromParams = $fromParams->toArray();
        }

        if ($this->paymentMethodOptions === null) {
            if (! is_array($fromParams)) {
                return null;
            }

            /** @var array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}} $fromParams */
            return $fromParams;
        }

        if (! is_array($fromParams)) {
            return $this->paymentMethodOptions;
        }

        /** @var array{card?: array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}, bdo_installment?: array{installment_types?: array<int, InstallmentType|string>, payment_terms?: array<int, int|string>}} $merged */
        $merged = self::mergeOptionTrees($fromParams, $this->paymentMethodOptions);

        return $merged;
    }

    /**
     * Recursively merge associative option trees, normalizing nested DataObjects and replacing lists whole.
     *
     * @param  array<array-key, mixed>  $base
     * @param  array<array-key, mixed>  $incoming
     * @return array<array-key, mixed>
     */
    protected static function mergeOptionTrees(array $base, array $incoming): array
    {
        foreach ($incoming as $key => $value) {
            $existing = $base[$key] ?? null;

            if ($existing instanceof DataObject) {
                $existing = $existing->toArray();
            }

            if ($value instanceof DataObject) {
                $value = $value->toArray();
            }

            if (
                is_array($value)
                && is_array($existing)
                && $value !== []
                && $existing !== []
                && ! array_is_list($value)
                && ! array_is_list($existing)
            ) {
                $base[$key] = self::mergeOptionTrees($existing, $value);

                continue;
            }

            $base[$key] = $value;
        }

        return $base;
    }

    /**
     * Merge any raw metadata passed via withParam()/withParams() with fluent metadata (fluent keys win).
     *
     * @return array<string, scalar>|null
     */
    protected function resolvedMetadata(): ?array
    {
        $raw = $this->params['metadata'] ?? null;
        $base = [];

        if (is_array($raw)) {
            foreach ($raw as $key => $value) {
                if ($value instanceof BackedEnum) {
                    $base[(string) $key] = $value->value;
                } elseif ($value instanceof Stringable) {
                    $base[(string) $key] = (string) $value;
                } elseif (is_scalar($value)) {
                    $base[(string) $key] = $value;
                }
            }
        }

        $merged = [...$base, ...$this->metadata];

        return $merged === [] ? null : $merged;
    }
}
