<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;

final class WebhookPayload
{
    /**
     * Build a realistic webhook event payload for the given event type.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function make(WebhookEventType|string $type, array $data = []): array
    {
        $type = $type instanceof WebhookEventType ? $type->value : $type;
        $token = Str::random(24);
        $now = CarbonImmutable::now()->getTimestamp();

        $resource = self::withTestIdentifiers(self::baseData(Str::before($type, '.')), $token);
        $resource = array_replace($resource, $data);
        $resource = array_replace($resource, self::adjustments($type, $resource, $token), $data);

        return [
            'id' => "evt_test_{$token}",
            'resource' => 'event',
            'type' => $type,
            'livemode' => false,
            'pending_webhooks' => 0,
            'data' => $resource,
            'previous_attributes' => [],
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /**
     * Build the event a webhook of the given event class dispatches, such as to call a listener directly.
     *
     * The webhook type comes from the class, so the event and its data
     * always agree. $data is merged over the event's resource, as in make().
     * WebhookReceived has no type of its own: build it from a payload with
     * new WebhookReceived(WebhookPayload::make($type)).
     *
     * @template TEvent of PayrexEvent<PayrexObject>
     *
     * @param  class-string<TEvent>  $eventClass
     * @param  array<string, mixed>  $data
     * @return TEvent
     */
    public static function event(string $eventClass, array $data = []): PayrexEvent
    {
        foreach (WebhookEventType::cases() as $type) {
            if ($type->eventClass() === $eventClass) {
                return new $eventClass(self::make($type, $data));
            }
        }

        throw new InvalidArgumentException("[{$eventClass}] is not the event of a PayRex webhook type. For WebhookReceived, use new WebhookReceived(WebhookPayload::make(\$type)).");
    }

    /**
     * Build the Payrex-Signature header value for the given payload.
     */
    public static function signature(string $payload, string $secret, ?int $timestamp = null, bool $live = false): string
    {
        $timestamp ??= CarbonImmutable::now()->getTimestamp();
        $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        return $live
            ? "t={$timestamp},te=,li={$signature}"
            : "t={$timestamp},te={$signature},li=";
    }

    /**
     * Get the sample resource the event carries.
     *
     * @return array<array-key, mixed>
     */
    protected static function baseData(string $resource): array
    {
        if (Stub::exists($resource)) {
            return Stub::load($resource);
        }

        if ($resource === 'cash_balance') {
            return [
                'id' => 'cb_xxxxx',
                'resource' => 'cash_balance',
                'amount' => 100000,
                'currency' => 'PHP',
                'status' => 'funds_available',
                'livemode' => false,
            ];
        }

        return ['id' => 'res_xxxxx', 'resource' => $resource, 'livemode' => false];
    }

    /**
     * Replace the sanitized placeholders in every string with one test token.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    protected static function withTestIdentifiers(array $data, string $token): array
    {
        array_walk_recursive($data, function (mixed &$value) use ($token): void {
            if (is_string($value)) {
                $value = str_replace('xxxxx', "test_{$token}", $value);
            }
        });

        return $data;
    }

    /**
     * Get the attribute changes that make the resource match the event type.
     *
     * @param  array<array-key, mixed>  $resource
     * @return array<array-key, mixed>
     */
    protected static function adjustments(string $type, array $resource, string $token): array
    {
        $amount = $resource['amount'] ?? null;

        return match ($type) {
            'payment_intent.succeeded' => ['status' => 'succeeded', 'amount_received' => $amount],
            'payment_intent.amount_capturable' => ['status' => 'awaiting_capture', 'amount_capturable' => $amount],
            'payment.refunded' => ['refunded' => true, 'amount_refunded' => $amount],
            'setup_intent.succeeded' => ['status' => 'succeeded', 'payment_method_id' => "pm_test_{$token}"],
            'checkout_session.expired' => ['status' => 'expired'],
            'payout.created' => ['status' => 'pending'],
            'payout.deposited' => ['status' => 'successful'],
            'billing_statement.created',
            'billing_statement.updated',
            'billing_statement.deleted' => ['status' => 'draft', 'due_at' => 0, 'finalized_at' => 0, 'payment_intent' => null],
            'billing_statement.finalized',
            'billing_statement.sent',
            'billing_statement.will_be_due',
            'billing_statement.overdue' => ['status' => 'open'],
            'billing_statement.voided' => ['status' => 'void'],
            'billing_statement.marked_uncollectible' => ['status' => 'uncollectible'],
            'billing_statement.paid' => self::paidBillingStatement($resource),
            default => [],
        };
    }

    /**
     * Mark a billing statement and its nested payment intent as paid.
     *
     * @param  array<array-key, mixed>  $resource
     * @return array<array-key, mixed>
     */
    protected static function paidBillingStatement(array $resource): array
    {
        $paymentIntent = $resource['payment_intent'] ?? null;

        if (! is_array($paymentIntent)) {
            return ['status' => 'paid'];
        }

        return ['status' => 'paid', 'payment_intent' => array_replace($paymentIntent, ['status' => 'succeeded'])];
    }
}
