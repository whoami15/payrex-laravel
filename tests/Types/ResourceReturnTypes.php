<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Facades\Payrex;

/**
 * Consumer code that PHPStan must accept; never run.
 *
 * `composer analyse` fails when a resource method stops returning the
 * item type a consumer relies on.
 */
final class ResourceReturnTypes
{
    public function lazyKeepsItsItemType(): ?string
    {
        return Payrex::customers()->lazy()->first()?->email;
    }

    public function lazyPayoutTransactionsCanBeSummed(): int
    {
        return Payrex::payoutTransactions()->lazy('po_xxxxx')
            ->sum(fn (PayoutTransaction $transaction): int => $transaction->amount ?? 0);
    }

    public function paginatedPayoutTransactionsKeepTheirItemType(): ?int
    {
        return Payrex::payoutTransactions()->paginate('po_xxxxx')->getCollection()->first()?->netAmount;
    }

    public function aListPageSaysWhetherItIsEmpty(): ?string
    {
        $customers = Payrex::customers()->list();

        return $customers->isNotEmpty() ? $customers->first()?->email : null;
    }
}
