<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class PayoutTransactionResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/payouts';
    }

    /**
     * List the transactions a payout settled, newest first.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<PayoutTransaction>
     *
     * @throws PayrexException
     */
    public function list(
        string $payoutId,
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(PayoutTransaction::class, $this->path($payoutId, 'transactions'), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
        ]));
    }
}
