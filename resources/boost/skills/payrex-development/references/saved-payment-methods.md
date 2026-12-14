# Customers and Saved Payment Methods

Add `HasPayrexCustomer` to the model and publish its column with `php artisan vendor:publish --tag="payrex-migrations"`. The trait passes the model's customer ID to every call.

```php
use Illuminate\Foundation\Auth\User as Authenticatable;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;

class User extends Authenticatable
{
    use HasPayrexCustomer;
}
```

```php
// Save a method once; PayRex.js completes the setup intent with its client secret
$setupIntent = $user->createPayrexSetupIntent(
    paymentMethods: ['gcash', 'maya'],
    usage: 'off_session',
);

// Charge it later without the customer present
$paymentIntent = $user->chargeWithPayrex(
    99900,
    $user->payment_method_id,
    paymentMethods: ['gcash'],
    description: 'Pro Plan, December',
);
```

- Keep the saved method from `SetupIntentSucceeded`: `User::findByPayrexCustomerId($event->data()->customerId)?->update(['payment_method_id' => $event->data()->paymentMethodId])`.
- `chargeWithPayrex()` usually returns a payment intent that is still processing. `PaymentIntentSucceeded` arrives when it is paid. PayRex sends no webhook when it is declined, so save the intent's ID and retrieve it later, for example in a scheduled task: `isSucceeded()` means paid, `hasFailed()` means declined.
- `chargeWithPayrex()` throws a `ChargeUnconfirmedException` when the customer may have been charged, such as after a timeout. Catch it, save the ID of its `paymentIntent`, and retrieve that intent before you charge again. After any other `PayrexException` from this method the customer was not charged.
- This works in test mode right away. Before going live, ask PayRex's support to enable recurring payments for the account.
- With a `PaymentMethod` object instead of an ID, `chargeWithPayrex()` takes the payment method's type from it, so leave `paymentMethods:` out.
- `$user->ensurePayrexCustomerId()` returns the customer ID and creates the customer only when the model has none. Requests that do this at the same time use the same customer.
- `$user->payrexCheckout()` and `$user->payrexPaymentIntent($amount)` start a builder for the customer.
- `$user->payrexPaymentMethods()` lists the saved methods, and `$user->deletePayrexPaymentMethod($id)` removes one.
- `$user->replicate()` leaves the customer ID out, so a copy starts without a PayRex customer.
