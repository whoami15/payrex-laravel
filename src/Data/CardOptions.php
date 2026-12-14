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
        array $attributes = [],
        public ?CaptureType $captureType = null,
        public array $allowedBins = [],
        public array $allowedFunding = [],
        public ?string $requestThreeDSecure = null,
    ) {
        $synced = array_filter([
            'capture_type' => $captureType?->value,
            'allowed_bins' => $allowedBins !== [] ? $allowedBins : null,
            'allowed_funding' => $allowedFunding !== [] ? $allowedFunding : null,
            'request_three_d_secure' => $requestThreeDSecure,
        ], fn (mixed $value): bool => $value !== null);

        parent::__construct($attributes === [] ? $synced : $attributes + $synced);
    }

    /**
     * Create a typed card options value object for sending to the PayRex API.
     *
     * @param  array<int, string>  $allowedBins
     * @param  array<int, string>  $allowedFunding
     */
    public static function make(
        CaptureType|string|null $captureType = null,
        array $allowedBins = [],
        array $allowedFunding = [],
    ): self {
        return self::from(array_filter([
            'capture_type' => $captureType instanceof CaptureType ? $captureType->value : $captureType,
            'allowed_bins' => $allowedBins !== [] ? array_values($allowedBins) : null,
            'allowed_funding' => $allowedFunding !== [] ? array_values($allowedFunding) : null,
        ], fn (mixed $value): bool => $value !== null));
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
