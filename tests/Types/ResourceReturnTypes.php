<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\PageSessionLineItem;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PayoutTransaction;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Events\PaymentIntentSucceeded;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\RateLimitException;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;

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

        return $first?->last4() ?? $lazy?->phone();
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
            ->filter(fn (Customer $customer): bool => $customer->isTest())
            ->map(fn (Customer $customer): string => $customer->id)
            ->values()
            ->all();
    }

    public function clientAndDtoHelpersHaveExactTypes(PayrexApiException $exception): string
    {
        $label = PaymentMethodType::QrPh->label();
        $publicKey = Payrex::publicKey();
        $formatted = Payrex::formatAmount(Payrex::toCentavos('100.50'));
        $retryable = $exception->isRetryable() || $exception->hasErrorCode(ErrorCode::ParameterInvalid) || $exception->hasErrorCode('custom_code');

        return "{$label}:{$publicKey}:{$formatted}:".($retryable ? '1' : '0');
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

    public function domainHelpersAndAmountShortcuts(
        Payment $payment,
        PaymentIntent $intent,
        CheckoutSession $session,
        SetupIntent $setupIntent,
        BillingStatement $statement,
        PaymentMethod $method,
        PageSessionLineItem $pageLineItem,
        PaymentIntentSucceeded $event,
        ProcessWebhook $job,
        RateLimitException $rateLimit,
    ): bool {
        $decimal = Payrex::toDecimal(99950);
        $major = Payrex::toMajor(99950);
        $tags = $job->tags();
        $displayName = $job->displayName();
        $prev = $event->previousAttribute('status');
        $captureType = $session->captureType;
        $retryAfter = $rateLimit->retryAfter;
        $formattedConsolidated = $payment->formattedConsolidatedNetAmount();
        $formattedPrice = $pageLineItem->formattedPriceAmount();
        $formattedTotal = $pageLineItem->formattedTotalAmount();

        return $payment->isRefundable()
            && $intent->canBeCaptured()
            && $intent->canBeCanceled()
            && $setupIntent->canBeCanceled()
            && $statement->canBeVoided()
            && $method->isWallet()
            && $captureType instanceof CaptureType
            && $retryAfter !== 0
            && $formattedConsolidated !== ''
            && $formattedPrice !== ''
            && $formattedTotal !== ''
            && $decimal !== ''
            && $major > 0
            && $tags !== []
            && $displayName !== ''
            && $prev !== null;
    }
}
