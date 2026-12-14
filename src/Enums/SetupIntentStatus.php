<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum SetupIntentStatus: string
{
    case AwaitingPaymentMethod = 'awaiting_payment_method';
    case AwaitingAction = 'awaiting_action';
    case AwaitingNextAction = 'awaiting_next_action';
    case Processing = 'processing';
    case Succeeded = 'succeeded';
    case Canceled = 'canceled';
}
