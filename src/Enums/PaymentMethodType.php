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

    /**
     * Get the human-readable display label for this payment method.
     */
    public function label(): string
    {
        return match ($this) {
            self::Card => 'Credit / Debit Card',
            self::GCash => 'GCash',
            self::Maya => 'Maya',
            self::BillEase => 'BillEase',
            self::QrPh => 'QR Ph',
            self::BdoInstallment => 'BDO Installment',
            self::ShopeePay => 'ShopeePay',
        };
    }
}
