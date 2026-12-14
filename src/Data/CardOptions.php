<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * @phpstan-type CardOptionsInput array{capture_type?: CaptureType|string, allowed_bins?: array<int, string>, allowed_funding?: array<int, string>}
 */
final readonly class CardOptions extends DataObject
{
    /**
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
     * Create a typed card options value object for sending to the PayRex API.
     *
     * @param  array<int, string>|null  $allowedBins
     * @param  array<int, string>|null  $allowedFunding
     */
    public static function make(
        CaptureType|string|null $captureType = null,
        ?array $allowedBins = null,
        ?array $allowedFunding = null,
    ): self {
        return self::from(FormEncoder::normalize([
            'capture_type' => $captureType,
            'allowed_bins' => $allowedBins,
            'allowed_funding' => $allowedFunding,
        ]));
    }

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
