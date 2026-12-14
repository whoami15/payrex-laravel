<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Enums;

enum PaymentOrigin: string
{
    case Api = 'api';
    case BillingStatement = 'billing_statement';
    case QrphStandee = 'qrph_standee';
    case Pages = 'pages';
    case Shopify = 'shopify';
}
