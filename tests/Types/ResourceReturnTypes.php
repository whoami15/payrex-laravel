<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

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

    public function paginatedAndLazyCustomerPaymentMethodsKeepTheirItemType(): ?string
    {
        $first = Payrex::customers()->paginatePaymentMethods('cus_xxxxx')->getCollection()->first();
        $lazy = Payrex::customers()->lazyPaymentMethods('cus_xxxxx')->first();

        return $first?->card()->last4 ?? $lazy?->phone();
    }

    public function aListPageSaysWhetherItIsEmpty(): ?string
    {
        $customers = Payrex::customers()->list();

        return $customers->isNotEmpty() ? $customers->first()?->email : null;
    }

    /**
     * @return array<int, string>
     */
    public function collectionHelpersKeepTypes(): array
    {
        return Payrex::customers()->list()
            ->collect()
            ->filter(fn (Customer $customer): bool => $customer->isTestMode())
            ->map(fn (Customer $customer): string => $customer->id)
            ->values()
            ->all();
    }

    public function clientAndDtoHelpersHaveExactTypes(PayrexApiException $exception): string
    {
        $publicKey = Payrex::publicKey();
        $retryable = $exception->isRetryable() || $exception->hasErrorCode(ErrorCode::ParameterInvalid) || $exception->hasErrorCode('custom_code');

        return "{$publicKey}:".($retryable ? '1' : '0');
    }

    public function billingStatementRedirects(): PayrexRedirect
    {
        return Payrex::billingStatements()->retrieve('bstm_xxxxx')->redirect();
    }

    public function billingStatementLineItemRetrieveAndPaymentHelpers(Payment $payment): ?string
    {
        $item = Payrex::billingStatementLineItems()->retrieve('bstm_li_xxxxx');
        $qrph = $payment->qrph();
        $fields = $payment->pageSessionCustomFields();
        $lineItems = $payment->pageSessionLineItems();

        $institution = $qrph?->accountInstitutionName;
        $fieldValue = isset($fields[0]) ? $fields[0]->value : null;
        $productName = isset($lineItems[0]) ? $lineItems[0]->productName : null;

        return $institution
            ?? $fieldValue
            ?? $productName
            ?? $item->description;
    }

    public function domainHelpers(
        Payment $payment,
        PaymentIntent $intent,
        CheckoutSession $session,
        SetupIntent $setupIntent,
        BillingStatement $statement,
        PaymentMethod $method,
        PaymentIntentSucceeded $event,
    ): bool {
        $previousStatus = $event->previousAttributes()['status'] ?? null;
        $captureType = $session->captureType;

        return $payment->isPaid()
            && $intent->canBeCaptured()
            && $intent->canBeCanceled()
            && $setupIntent->canBeCanceled()
            && $statement->canBeVoided()
            && $method->isCard()
            && $captureType instanceof CaptureType
            && $previousStatus !== null;
    }
}
