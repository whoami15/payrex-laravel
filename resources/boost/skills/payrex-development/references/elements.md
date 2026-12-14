# Payment Form on Your Page (Elements)

Create a payment intent on the server and give its client secret to PayRex.js. Load PayRex.js from PayRex with `<script src="https://js.payrexhq.com"></script>`, never from a copy, and start it with the public key: `window.Payrex(publicKey)`.

Keep one payment intent per order, or a customer can pay the same order twice. Save its ID in a nullable `payment_intent_id` column and look at that intent first:

```php
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use LegionHQ\LaravelPayrex\Data\PaymentIntent;
use LegionHQ\LaravelPayrex\Facades\Payrex;

final class OrderPaymentController
{
    public function __invoke(Order $order): JsonResponse
    {
        Gate::authorize('pay', $order); // only the order's owner, and only while it is pending

        // Two requests at the same moment get the same payment intent
        $paymentIntent = Cache::lock("payment:{$order->id}", 60)->block(10, function () use ($order) {
            $order->refresh();

            return $this->reusableIntent($order) ?? $this->createIntent($order);
        });

        return response()->json(['client_secret' => $paymentIntent->clientSecret]);
    }

    protected function reusableIntent(Order $order): ?PaymentIntent
    {
        if ($order->payment_intent_id === null) {
            return null;
        }

        $paymentIntent = Payrex::paymentIntents()->retrieve($order->payment_intent_id);

        if ($paymentIntent->isSucceeded() || $paymentIntent->isProcessing() || $paymentIntent->isAwaitingCapture()) {
            abort(409, 'This order is already paid or being paid.');
        }

        if ($paymentIntent->isCanceled()) {
            return null;
        }

        // The total may have changed since the intent was created
        return $paymentIntent->amount === $order->total
            ? $paymentIntent
            : Payrex::paymentIntents()->update($paymentIntent, amount: $order->total);
    }

    protected function createIntent(Order $order): PaymentIntent
    {
        $paymentIntent = Payrex::paymentIntents()->create(
            $order->total,
            paymentMethods: ['card', 'gcash', 'maya'],
            description: "Order #{$order->id}",
            metadata: ['order_id' => (string) $order->id],
        );

        $order->update(['payment_intent_id' => $paymentIntent->id]);

        return $paymentIntent;
    }
}
```

- A form that is already open charges the old total until the page loads again. Where the app changes the total of an unpaid order, update the intent's `amount` too.
- When PayRex.js returns to your page with `payment_intent_client_secret` in the URL, read the intent with `Payrex::paymentIntents()->retrieveByClientSecret($request->string('payment_intent_client_secret')->value())`. It throws `InvalidClientSecretException` for a secret that is malformed or does not match. Show the result there, and fulfil the order in the webhook listener.
- On several servers, the lock needs a cache store the servers share.

## Hold a Card Payment and Capture It Later

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$paymentIntent = Payrex::paymentIntent(50000)
    ->paymentMethods(['card'])
    ->manualCapture()
    ->create();
```

`PaymentIntentAmountCapturable` arrives when the amount is held. Then capture all of it, capture a part, or release it:

- `Payrex::paymentIntents()->capture($paymentIntent->id, $order->total)` captures all of it.
- `Payrex::paymentIntents()->capture($paymentIntent->id, 42000)` captures a part. PayRex releases the rest, and an intent can be captured only once.
- `Payrex::paymentIntents()->cancel($paymentIntent->id)` releases the hold.

`$paymentIntent->captureBeforeAt` is the deadline, and `$paymentIntent->canBeCaptured()` is false after it.
