<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stringable;

final class CustomerAlreadyCreatedException extends LogicException
{
    /**
     * Create an exception for a model that already has a PayRex customer.
     */
    public static function forModel(Model $model, string $customerId): self
    {
        return new self(sprintf(
            '%s [%s] already has PayRex customer [%s].',
            class_basename($model),
            self::describeKey($model),
            $customerId,
        ));
    }

    /**
     * Describe the model's primary key for the message.
     */
    protected static function describeKey(Model $model): string
    {
        $key = $model->getKey();

        return is_scalar($key) || $key instanceof Stringable ? (string) $key : get_debug_type($key);
    }
}
