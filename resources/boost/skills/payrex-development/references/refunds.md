# Refunds

```php
use LegionHQ\LaravelPayrex\Enums\RefundReason;
use LegionHQ\LaravelPayrex\Facades\Payrex;

// A part of the payment
$refund = Payrex::refunds()->create(
    $order->payment_id, // pay_…, kept from $paymentIntent->latestPaymentId
    5000,
    RefundReason::RequestedByCustomer,
    remarks: 'Changed their mind.',
);

// Everything that is left of it
$refund = Payrex::refunds()->full($order->payment_id, RefundReason::RequestedByCustomer);
```

- Show a refund button only while `$payment->refundableAmount()` is above 0, and not for a QR Ph payment, which PayRex cannot refund: the package does not check the payment method.
- PayRex sets `refunded` to `true` for partial refunds too. `$payment->isFullyRefunded()` and `$payment->isPartiallyRefunded()` tell them apart.
- `full()` throws `InvalidStateException` when nothing is left to refund.
- The refund's final status arrives with `RefundUpdated`.
- A refund is never retried and PayRex has no idempotency keys, so claim the order first: `Order::query()->whereKey($order->id)->where('status', 'paid')->update(['status' => 'refunding'])` returns `1` for only one request. Set it back only when PayRex refused the refund: `$exception->isClientError() && ! $exception->isRetryable()`.
