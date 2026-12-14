<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class NextAction extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $type = null,
        public ?string $redirectUrl = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            type: self::castString($attributes, 'type'),
            redirectUrl: self::castString($attributes, 'redirect_url'),
        );
    }
}
