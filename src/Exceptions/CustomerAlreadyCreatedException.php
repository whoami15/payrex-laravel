<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LegionHQ\LaravelPayrex\Exceptions\Concerns\DescribesModel;
use LogicException;

final class CustomerAlreadyCreatedException extends LogicException
{
    use DescribesModel;

    /** @internal */
    public static function forModel(Model $model, string $customerId): self
    {
        return new self(self::describeModel($model)." already has PayRex customer [{$customerId}].");
    }
}
