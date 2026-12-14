<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Data;

use LegionHQ\LaravelPayrex\Enums\ErrorCode;

final readonly class ApiError extends DataObject
{
    /**
     * Create a new API error instance.
     *
     * @param  array<array-key, mixed>  $attributes
     */
    public function __construct(
        array $attributes,
        public ?ErrorCode $code = null,
        public ?string $detail = null,
        public ?string $parameter = null,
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
        if ($this->code !== null) {
            return $this->code->value;
        }

        $code = self::castString($this->attributes, 'code');

        return $code === '' ? null : $code;
    }
}
