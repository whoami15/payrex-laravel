<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Enums\PayoutTransactionType;
use LegionHQ\LaravelPayrex\PayrexClient;

it('lists payout transactions', function () {
    Http::fake(['https://api.payrexhq.com/payouts/po_xxxxx/transactions' => Http::response(loadFixture('payout_transaction/list.json'))]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $result = $client->payoutTransactions()->list('po_xxxxx');

    expect($result)->toBeInstanceOf(PayrexCollection::class)
        ->and($result->data)->toHaveCount(1)
        ->and($result->data[0])->toBeInstanceOf(PayoutTransaction::class)
        ->and($result->data[0]->id)->toBe('po_txn_xxxxx')
        ->and($result->data[0]->amount)->toBe(4569600)
        ->and($result->data[0]->netAmount)->toBe(2664200)
        ->and($result->data[0]->transactionId)->toBe('pay_xxxxx')
        ->and($result->data[0]->transactionType)->toBe(PayoutTransactionType::Payment);

    Http::assertSent(fn ($r) => $r->url() === 'https://api.payrexhq.com/payouts/po_xxxxx/transactions'
        && $r->method() === 'GET'
    );
});

it('paginates the transactions of a payout', function () {
    Http::fake(['https://api.payrexhq.com/payouts/po_xxxxx/transactions*' => Http::response([
        ...loadFixture('payout_transaction/list.json'),
        'has_more' => true,
    ])]);

    $client = PayrexClient::make(secretKey: 'sk_test_123', baseUrl: 'https://api.payrexhq.com');
    $paginator = $client->payoutTransactions()->paginate('po_xxxxx', perPage: 1);

    expect($paginator)->toBeInstanceOf(PayrexCursorPaginator::class)
        ->and($paginator->items())->toHaveCount(1)
        ->and($paginator->items()[0])->toBeInstanceOf(PayoutTransaction::class)
        ->and($paginator->hasMorePages())->toBeTrue()
        ->and($paginator->nextCursor()?->parameter('id'))->toBe($paginator->items()[0]->id);

    Http::assertSent(fn ($request) => $request->url() === 'https://api.payrexhq.com/payouts/po_xxxxx/transactions?limit=1'
        && $request->method() === 'GET');
});
