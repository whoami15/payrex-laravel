# Hosted Checkout

`redirect()` sends the customer to PayRex's payment page: a 303 redirect, or a 409 with `X-Inertia-Location` for an Inertia visit.

Keep one open session per order. A controller that creates a session on every click lets a customer pay the same order twice, so save the session's ID in a nullable `checkout_session_id` column on the order and look at that session first:

```php
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use LegionHQ\LaravelPayrex\Data\CheckoutSession;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;
use LegionHQ\LaravelPayrex\Http\PayrexRedirect;

final class OrderCheckoutController
{
    public function store(Order $order): PayrexRedirect
    {
        Gate::authorize('pay', $order); // only the order's owner, and only while it is pending

        // Two requests at the same moment get the same session
        $session = Cache::lock("checkout:{$order->id}", 120)->block(10, function () use ($order) {
            $order->refresh();

            return $this->openSession($order) ?? $this->createSession($order);
        });

        return $session->redirect();
    }

    protected function openSession(Order $order): ?CheckoutSession
    {
        if ($order->checkout_session_id === null) {
            return null;
        }

        $session = Payrex::checkoutSessions()->retrieve($order->checkout_session_id);

        // Paid, being confirmed or held on the card, even if the webhook has not arrived yet
        if (
            $session->isCompleted()
            || $session->paymentIntent?->isSucceeded()
            || $session->paymentIntent?->isProcessing()
            || $session->paymentIntent?->isAwaitingCapture()
        ) {
            abort(409, 'This order is already paid or being paid.');
        }

        // The total changed, so this session would charge the old one
        if ($session->isActive() && $session->totalAmount() !== $order->total) {
            Payrex::checkoutSessions()->expire($session);

            return null;
        }

        return $session->isActive() ? $session : null;
    }

    protected function createSession(Order $order): CheckoutSession
    {
        $session = Payrex::checkout()
            ->item("Order #{$order->id}", $order->total)
            ->paymentMethods([PaymentMethodType::Card, PaymentMethodType::GCash, PaymentMethodType::Maya])
            ->successUrl(route('checkout.success'))
            ->cancelUrl(route('checkout.cancel'))
            ->withMetadata('order_id', (string) $order->id)
            ->create();

        $order->update(['checkout_session_id' => $session->id]);

        return $session;
    }
}
```

- PayRex copies the session's `metadata` to its payment intent, so the `PaymentIntentSucceeded` listener in `webhooks.md` finds the order.
- Until the next click, a PayRex page the customer still has open charges the old total. Where the app changes the total of an unpaid order, expire its session too.
- An unpaid session sends `CheckoutSessionExpired`. `Payrex::checkoutSessions()->expire($id)` ends one early.
- The lock has to outlast the PayRex requests inside it, up to three of 30 seconds each. With `PAYREX_RETRIES`, add 30 seconds for each retry. On several servers, it needs a cache store the servers share.
