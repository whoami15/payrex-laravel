<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Stringable;

final class CustomerNotCreatedException extends LogicException
{
    /**
     * Create an exception for a model that has no PayRex customer yet.
     */
    public static function forModel(Model $model): self
    {
        return new self(sprintf(
            '%s [%s] has no PayRex customer yet. Call createAsPayrexCustomer() first.',
            class_basename($model),
            self::describeKey($model),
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
