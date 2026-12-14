<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\CaptureType;

final readonly class CardOptions extends DataObject
{
    /**
     * Create a new card options instance.
     *
     * @param  array<array-key, mixed>  $attributes
     * @param  list<string>  $allowedBins
     * @param  list<string>  $allowedFunding
     */
    public function __construct(
        array $attributes,
        public ?CaptureType $captureType = null,
        public array $allowedBins = [],
        public array $allowedFunding = [],
        public ?string $requestThreeDSecure = null,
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
            captureType: self::castEnum($attributes, 'capture_type', CaptureType::class),
            allowedBins: self::castStrings($attributes, 'allowed_bins'),
            allowedFunding: self::castStrings($attributes, 'allowed_funding'),
            requestThreeDSecure: self::castString($attributes, 'request_three_d_secure'),
        );
    }
}
