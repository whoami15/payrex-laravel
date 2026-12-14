<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Testing\PayrexFake;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

/**
 * Consumer test code that PHPStan must accept; never run.
 *
 * `composer analyse` fails when a testing helper stops accepting what a
 * test passes or stops returning the type a test relies on.
 */
final class TestingHelperTypes
{
    public function sequenceIsAFakeResponse(): void
    {
        Payrex::fake([
            'GET payment_intents/*' => PayrexFake::sequence(['status' => 'processing'], null, PayrexFake::error(404, 'resource_not_found', 'Not found.')),
        ]);
    }

    public function eventKeepsItsDataType(): ?int
    {
        return WebhookPayload::event(PaymentIntentSucceeded::class, ['amount' => 5000])->data()->amountReceived;
    }
}
