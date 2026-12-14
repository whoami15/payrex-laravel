<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Exceptions\Concerns;

use Illuminate\Database\Eloquent\Model;
use Stringable;

/** @internal */
trait DescribesModel
{
    /**
     * Name a model with its key, such as "User [5]".
     */
    protected static function describeModel(Model $model): string
    {
        $key = $model->getKey();
        $shownKey = is_scalar($key) || $key instanceof Stringable ? (string) $key : get_debug_type($key);

        return class_basename($model)." [{$shownKey}]";
    }
}
