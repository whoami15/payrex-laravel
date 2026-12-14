<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use Illuminate\Support\LazyCollection;
use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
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
        Payout|string $payoutId,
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

    /**
     * Get a page of the transactions a payout settled as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<PayoutTransaction>
     *
     * @throws PayrexException
     */
    public function paginate(
        Payout|string $payoutId,
        int $perPage = 10,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(PayoutTransaction::class, $this->path($payoutId, 'transactions'), $perPage, $params, $options);
    }

    /**
     * Iterate over every transaction a payout settled, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazy() is called.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, PayoutTransaction>
     */
    public function lazy(
        Payout|string $payoutId,
        int $chunkSize = 100,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(PayoutTransaction::class, $this->path($payoutId, 'transactions'), $chunkSize, $params);
    }
}
