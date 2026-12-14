<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Tests\Types;

use Illuminate\Support\Collection;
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
        Payrex::customerSessions()->create('cus_xxxxx', components: ['payment_element' => ['payment_method_save' => 'enabled', 'payment_method_remove' => 'disabled']]);

        // @phpstan-ignore argument.type (PayRex accepts only "enabled" or "disabled")
        Payrex::customerSessions()->create('cus_xxxxx', components: ['payment_element' => ['payment_method_save' => 'on']]);
    }
}
