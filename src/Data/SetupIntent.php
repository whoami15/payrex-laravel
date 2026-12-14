<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\SetupIntentStatus;
use LegionHQ\LaravelPayrex\Enums\SetupIntentUsage;

final readonly class SetupIntent extends PayrexObject
{
    /**
     * Create a new setup intent instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $paymentMethods
     */
    public function __construct(
        array $attributes,
        public ?string $clientSecret = null,
        public ?string $description = null,
        public ?string $paymentMethodId = null,
        public ?string $returnUrl = null,
        public ?SetupIntentStatus $status = null,
        public ?SetupIntentUsage $usage = null,
        public array $paymentMethods = [],
        public ?NextAction $nextAction = null,
        public ?Customer $customer = null,
        public ?string $customerId = null,
    ) {
        parent::__construct($attributes);
    }

    /**
     * Create a new instance from an array of API attributes.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            clientSecret: self::castString($attributes, 'client_secret'),
            description: self::castString($attributes, 'description'),
            paymentMethodId: self::castString($attributes, 'payment_method_id'),
            returnUrl: self::castString($attributes, 'return_url'),
            status: self::castEnum($attributes, 'status', SetupIntentStatus::class),
            usage: self::castEnum($attributes, 'usage', SetupIntentUsage::class),
            paymentMethods: self::castStrings($attributes, 'payment_methods'),
            nextAction: self::castObject($attributes, 'next_action', NextAction::class),
            customer: self::castRelation($attributes, 'customer', Customer::class),
            customerId: self::castRelationId($attributes, 'customer'),
        );
    }
}
