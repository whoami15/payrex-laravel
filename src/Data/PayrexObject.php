<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

readonly class PayrexObject extends DataObject
{
    /** @var array<string, class-string<PayrexObject>> */
    protected const array RESOURCE_MAP = [
        'payment_intent' => PaymentIntent::class,
        'payment' => Payment::class,
        'checkout_session' => CheckoutSession::class,
        'checkout_session_line_item' => CheckoutSessionLineItem::class,
        'refund' => Refund::class,
        'customer' => Customer::class,
        'billing_statement' => BillingStatement::class,
        'billing_statement_line_item' => BillingStatementLineItem::class,
        'payout' => Payout::class,
        'payout_transaction' => PayoutTransaction::class,
        'webhook' => WebhookEndpoint::class,
        'setup_intent' => SetupIntent::class,
        'payment_method' => PaymentMethod::class,
        'customer_session' => CustomerSession::class,
    ];

    public string $id;

    public ?string $resource;

    public ?bool $livemode;

    /** @var array<string, string> */
    public array $metadata;

    public ?CarbonImmutable $createdAt;

    public ?CarbonImmutable $updatedAt;

    /**
     * Create a new PayRex resource instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(array $attributes)
    {
        parent::__construct($attributes);

        $id = self::castString($attributes, 'id') ?? '';

        if ($id === '') {
            throw new InvalidArgumentException('A PayRex resource requires an "id" attribute.');
        }

        $this->id = $id;
        $this->resource = self::castString($attributes, 'resource');
        $this->livemode = self::castBool($attributes, 'livemode');
        $this->metadata = self::castMetadata($attributes);
        $this->createdAt = self::castTimestamp($attributes, 'created_at');
        $this->updatedAt = self::castTimestamp($attributes, 'updated_at');
    }

    /**
     * Construct the data object for the resource type the attributes name.
     *
     * @internal Used by RawResponse::toObject() for polymorphic DTO construction.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function constructFrom(array $attributes): self
    {
        return static::classFor($attributes['resource'] ?? null)::from($attributes);
    }

    /**
     * Determine if the attributes have the ID the constructor requires: a scalar that is not empty.
     *
     * @internal Used by castResources() and PayrexCollection to skip members the constructor would refuse.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function hasId(array $attributes): bool
    {
        return (self::castString($attributes, 'id') ?? '') !== '';
    }

    /**
     * Get the data object class for a PayRex resource type.
     *
     * @internal Used by constructFrom(), RawResponse and PayrexEvent::data().
     *
     * @return class-string<PayrexObject>
     */
    public static function classFor(mixed $resource): string
    {
        if (! is_string($resource)) {
            return self::class;
        }

        return static::RESOURCE_MAP[$resource] ?? self::class;
    }

    /**
     * Create a new instance from an array of API attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new static($attributes); // @phpstan-ignore new.static
    }

    /**
     * Determine whether this resource belongs to live mode.
     */
    public function isLive(): bool
    {
        return $this->livemode === true;
    }

    /**
     * Determine whether this resource belongs to test mode.
     */
    public function isTest(): bool
    {
        return $this->livemode === false;
    }

    /**
     * Get a metadata value by key, or the given default when absent.
     */
    public function metadata(string $key, ?string $default = null): ?string
    {
        return $this->metadata[$key] ?? $default;
    }

    /**
     * Read a related resource, filling its ID from the sibling "<key>_id" attribute when the nested object lacks one.
     *
     * @template TResource of PayrexObject
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<TResource>  $class
     * @return TResource|null
     */
    protected static function castRelation(array $attributes, string $key, string $class): ?PayrexObject
    {
        $value = $attributes[$key] ?? null;

        if (! is_array($value) || $value === []) {
            return null;
        }

        $id = self::castRelationId($attributes, $key);

        if ($id === null) {
            return null;
        }

        return $class::from(['id' => $id] + $value);
    }

    /**
     * Read the metadata, keeping the entries whose values are text, numbers, or booleans, as strings.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<string, string>
     */
    protected static function castMetadata(array $attributes): array
    {
        $metadata = [];

        foreach (self::castArray($attributes, 'metadata') as $key => $value) {
            if (is_bool($value)) {
                $metadata[(string) $key] = $value ? 'true' : 'false';

                continue;
            }

            if (is_scalar($value)) {
                $metadata[(string) $key] = (string) $value;
            }
        }

        return $metadata;
    }

    /**
     * Read the ID of a related resource from a bare ID, a nested object, or the sibling "<key>_id" attribute.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    protected static function castRelationId(array $attributes, string $key): ?string
    {
        $value = $attributes[$key] ?? null;

        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        if (! is_bool($value) && is_scalar($value)) {
            $string = (string) $value;

            if ($string !== '') {
                return $string;
            }
        }

        $siblingId = self::castString($attributes, "{$key}_id");

        return $siblingId === '' ? null : $siblingId;
    }

    /**
     * Read a list of nested resources, skipping members that have no ID.
     *
     * @template TResource of PayrexObject
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  class-string<TResource>  $class
     * @return list<TResource>
     */
    protected static function castResources(array $attributes, string $key, string $class): array
    {
        $value = $attributes[$key] ?? null;

        if (! is_array($value)) {
            return [];
        }

        $resources = [];

        foreach ($value as $member) {
            if (! is_array($member)) {
                continue;
            }

            if (! self::hasId($member)) {
                continue;
            }

            $resources[] = $class::from($member);
        }

        return $resources;
    }
}
