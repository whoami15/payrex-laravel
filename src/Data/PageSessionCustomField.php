<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class PageSessionCustomField extends DataObject
{
    /**
     * Create a new PayRex Page session custom field instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?string $id = null,
        public ?string $name = null,
        public ?string $value = null,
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
            id: self::castString($attributes, 'id'),
            name: self::castString($attributes, 'name'),
            value: self::castString($attributes, 'value'),
        );
    }
}
