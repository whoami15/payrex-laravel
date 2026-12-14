<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum PaymentMethodType: string
{
    case Card = 'card';
    case GCash = 'gcash';
    case Maya = 'maya';
    case BillEase = 'billease';
    case QrPh = 'qrph';
    case BdoInstallment = 'bdo_installment';
    case ShopeePay = 'shopeepay';
}
