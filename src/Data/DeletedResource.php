<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

final readonly class DeletedResource extends PayrexObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public bool $deleted = false,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            deleted: self::castBool($attributes, 'deleted') ?? false,
        );
    }
}
