<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\ErrorCode;

final readonly class ApiError extends DataObject
{
    /** @param  array<array-key, mixed>  $attributes */
    public function __construct(
        array $attributes,
        public ?ErrorCode $code = null,
        public ?string $detail = null,
        public ?string $parameter = null,
    ) {
        parent::__construct($attributes);
    }

    public static function from(array $attributes): static
    {
        return new self(
            attributes: $attributes,
            code: self::castEnum($attributes, 'code', ErrorCode::class),
            detail: self::castString($attributes, 'detail'),
            parameter: self::castString($attributes, 'parameter'),
        );
    }

    /**
     * Get the raw error code string, preserving codes not yet mapped to ErrorCode.
     */
    public function rawCode(): ?string
    {
        $code = self::castString($this->attributes, 'code');

        return $code === '' ? null : $code;
    }
}
