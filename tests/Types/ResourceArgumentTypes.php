<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use Illuminate\Support\Collection;
use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BdoInstallmentOptions;
use LegionHQ\LaravelPayrex\Data\BillingDetails;
use LegionHQ\LaravelPayrex\Data\BillingStatement;
use LegionHQ\LaravelPayrex\Data\BillingStatementLineItem;
use LegionHQ\LaravelPayrex\Data\CardOptions;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Data\Customer;
use LegionHQ\LaravelPayrex\Data\CustomerSession;
use LegionHQ\LaravelPayrex\Data\Payment;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Data\PaymentMethod;
use LegionHQ\LaravelPayrex\Data\PaymentMethodOptions;
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Data\Payout;
use LegionHQ\LaravelPayrex\Data\Refund;
use LegionHQ\LaravelPayrex\Data\SetupIntent;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\CaptureType;
use LegionHQ\LaravelPayrex\Enums\InstallmentType;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Tests\Models\UserWithPayrexCustomer;

/**
 * Consumer code that PHPStan must accept, or refuse where an ignore says so; never run.
 *
 * `composer analyse` fails when a resource argument's type stops accepting
 * what an app passes, and when an ignored error below stops being reported.
 */
final class ResourceArgumentTypes
{
    /**
     * @param  Collection<int, array{name: string, price: int, quantity: int}>  $items
     * @param  Collection<int, PaymentMethodType>  $enabledMethods
     * @param  Collection<int, WebhookEventType>  $events
     */
    public function listsBuiltWithCollectionsAndFilters(Collection $items, Collection $enabledMethods, Collection $events, bool $gcashEnabled): void
    {
        $lineItems = $items
            ->filter(fn (array $item): bool => $item['quantity'] > 0)
            ->map(fn (array $item): array => ['name' => $item['name'], 'amount' => $item['price'], 'quantity' => $item['quantity']])
            ->all();

        $paymentMethods = array_filter([PaymentMethodType::Card, $gcashEnabled ? PaymentMethodType::GCash : null]);

        Payrex::checkoutSessions()->create($lineItems, 'https://shop.test/success', 'https://shop.test/cancel', paymentMethods: $paymentMethods);
        Payrex::paymentIntents()->create(10000, paymentMethods: $enabledMethods->reject(PaymentMethodType::Maya)->all());
        Payrex::setupIntents()->create('cus_xxxxx', paymentMethods: $enabledMethods->all());
        Payrex::webhooks()->create('https://shop.test/payrex/webhook', $events->unique()->all());
        Payrex::webhooks()->update('wh_xxxxx', events: array_filter([WebhookEventType::PaymentIntentSucceeded, $gcashEnabled ? WebhookEventType::RefundCreated : null]));
    }

    public function metadataWithNumbersAndBooleans(UserWithPayrexCustomer $user, int $orderId): void
    {
        $metadata = ['order_id' => $orderId, 'total' => 999.5, 'gift' => true, 'source' => 'web'];

        Payrex::paymentIntents()->create(10000, metadata: $metadata);
        Payrex::refunds()->create('pay_xxxxx', 5000, 'others', metadata: $metadata);
        Payrex::customers()->list(metadata: ['tier' => 2]);
        $user->createPayrexSetupIntent(metadata: $metadata);
    }

    public function customerSessionComponents(): void
    {
        Payrex::customerSessions()->create('cus_xxxxx', components: ['payment_element' => ['payment_method_save' => 'enabled', 'payment_method_remove' => 'disabled', 'payment_method_redisplay' => 'enabled']]);

        // @phpstan-ignore argument.type (PayRex accepts only "enabled" or "disabled")
        Payrex::customerSessions()->create('cus_xxxxx', components: ['payment_element' => ['payment_method_save' => 'on']]);
    }

    public function typedValueObjectsAndFluentBuilders(UserWithPayrexCustomer $user, PaymentMethod $paymentMethod, bool $holdFunds): void
    {
        $billing = BillingDetails::make(
            phone: '+639171234567',
            address: Address::make(line1: '123 Ayala Ave', city: 'Makati', country: 'PH'),
        );

        $options = PaymentMethodOptions::make(
            card: CardOptions::make(captureType: CaptureType::Manual, allowedFunding: ['credit']),
            bdoInstallment: BdoInstallmentOptions::make([InstallmentType::Regular], ['3', '6', 12]),
        );

        $settings = PaymentSettings::make([PaymentMethodType::Card, PaymentMethodType::GCash], $options);

        Payrex::customers()->create('Juan', 'juan@example.com', billingDetails: $billing);
        Payrex::billingStatements()->create('cus_xxxxx', paymentSettings: $settings);
        Payrex::paymentIntents()->create(Payrex::toCentavos('999.50'), paymentMethodOptions: $options);
        Payrex::paymentIntents()->capture('pi_xxxxx');
        Payrex::paymentIntents()->attach('pi_xxxxx', $paymentMethod);
        Payrex::customers()->deletePaymentMethod('cus_xxxxx', $paymentMethod);

        $user->chargeWithPayrex(Payrex::toCentavos(150), $paymentMethod);

        $user->payrexCheckout()
            ->item('Pro Plan', Payrex::toCentavos(999))
            ->when($holdFunds, fn ($builder) => $builder->manualCapture())
            ->successUrl('https://shop.test/success')
            ->cancelUrl('https://shop.test/cancel')
            ->redirect();

        $user->payrexPaymentIntent(Payrex::toCentavos(500))
            ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::BdoInstallment])
            ->bdoInstallment([InstallmentType::Zero], ['3', '6'])
            ->withParam('return_url', 'https://shop.test/return')
            ->create();

        Payrex::paymentIntents()->create(10000, paymentMethodOptions: [
            'bdo_installment' => ['installment_types' => [InstallmentType::Regular], 'payment_terms' => ['3', '6']],
        ]);
    }

    public function crossResourceDtosAndFullRefunds(
        Customer $customer,
        Payment $payment,
        PaymentIntent $intent,
        CheckoutSession $session,
        Refund $refund,
        BillingStatement $statement,
        BillingStatementLineItem $lineItem,
        Payout $payout,
        PaymentMethod $method,
        SetupIntent $setupIntent,
        CustomerSession $customerSession,
        WebhookEndpoint $webhook,
    ): void {
        Payrex::paymentIntents()->create(10000, customerId: $customer);
        Payrex::paymentIntents()->retrieve($intent);
        Payrex::paymentIntents()->update($intent, description: 'Updated');
        Payrex::paymentIntents()->cancel($intent);
        Payrex::paymentIntents()->capture($intent);
        Payrex::paymentIntents()->attach($intent, $method);
        Payrex::payments()->retrieve($payment);
        Payrex::payments()->update($payment, description: 'Updated');
        Payrex::checkoutSessions()->retrieve($session);
        Payrex::checkoutSessions()->expire($session);
        Payrex::refunds()->full($payment);
        Payrex::refunds()->update($refund, metadata: ['reason' => 'updated']);
        Payrex::customers()->retrieve($customer);
        Payrex::customers()->update($customer, name: 'Updated');
        Payrex::customers()->delete($customer);
        Payrex::customers()->paymentMethods($customer);
        Payrex::customers()->deletePaymentMethod($customer, $method);
        Payrex::billingStatements()->create($customer);
        Payrex::billingStatements()->retrieve($statement);
        Payrex::billingStatements()->update($statement, description: 'Updated');
        Payrex::billingStatements()->delete($statement);
        Payrex::billingStatements()->finalize($statement);
        Payrex::billingStatements()->void($statement);
        Payrex::billingStatements()->markUncollectible($statement);
        Payrex::billingStatements()->send($statement);
        Payrex::billingStatementLineItems()->create($statement, 'Item', 10000, 1);
        Payrex::billingStatementLineItems()->update($lineItem, quantity: 2);
        Payrex::billingStatementLineItems()->delete($lineItem);
        Payrex::setupIntents()->create($customer);
        Payrex::setupIntents()->retrieve($setupIntent);
        Payrex::setupIntents()->cancel($setupIntent);
        Payrex::customerSessions()->create($customer, $intent);
        Payrex::customerSessions()->retrieve($customerSession);
        Payrex::webhooks()->retrieve($webhook);
        Payrex::webhooks()->update($webhook, description: 'Updated');
        Payrex::webhooks()->delete($webhook);
        Payrex::webhooks()->enable($webhook);
        Payrex::webhooks()->disable($webhook);
        Payrex::payoutTransactions()->list($payout);
        Payrex::payoutTransactions()->paginate($payout);
        Payrex::payoutTransactions()->lazy($payout);
    }
}
