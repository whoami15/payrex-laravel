<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PageSessionCustomField extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?string $id = null,
        public ?string $name = null,
        public ?string $value = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            id: self::castString($attributes, 'id'),
            name: self::castString($attributes, 'name'),
            value: self::castString($attributes, 'value'),
        );
    }
}
