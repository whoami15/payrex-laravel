<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum SetupIntentUsage: string
{
    case OnSession = 'on_session';
    case OffSession = 'off_session';
}
