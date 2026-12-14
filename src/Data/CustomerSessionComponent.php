<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class CustomerSessionComponent extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $component = null,
        public ?string $feature = null,
        public ?string $value = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            component: self::castString($attributes, 'component'),
            feature: self::castString($attributes, 'feature'),
            value: self::castString($attributes, 'value'),
        );
    }
}
