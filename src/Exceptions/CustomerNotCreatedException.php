<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LegionHQ\LaravelPayrex\Exceptions\Concerns\DescribesModel;
use LogicException;

final class CustomerNotCreatedException extends LogicException
{
    use DescribesModel;

    /** @internal */
    public static function forModel(Model $model): self
    {
        return new self(self::describeModel($model).' has no PayRex customer yet. Call createAsPayrexCustomer() first.');
    }
}
