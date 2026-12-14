<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum BillingDetailsCollection: string
{
    case Always = 'always';
    case Auto = 'auto';
}
