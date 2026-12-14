<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class DeletedResource extends PayrexObject
{
    /**
     * Create a new deleted resource instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public bool $deleted = false,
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
            deleted: self::castBool($attributes, 'deleted') ?? false,
        );
    }
}
