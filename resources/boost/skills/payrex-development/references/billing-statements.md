# Billing Statements

Create a draft, add its line items, set the due date, finalize it, and let PayRex email it:

```php
use LegionHQ\LaravelPayrex\Data\PaymentSettings;
use LegionHQ\LaravelPayrex\Enums\PaymentMethodType;
use LegionHQ\LaravelPayrex\Facades\Payrex;

$billingStatement = Payrex::billingStatements()->create(
    customerId: $user->ensurePayrexCustomerId(),
    description: 'February Retainer',
    paymentSettings: PaymentSettings::make(paymentMethods: [PaymentMethodType::Card, PaymentMethodType::GCash]),
    metadata: ['invoice_id' => (string) $invoice->id],
);

Payrex::billingStatementLineItems()->create($billingStatement, 'Engineering', unitPrice: 500000, quantity: 2);
Payrex::billingStatements()->update($billingStatement, dueAt: now()->addDays(30));

$billingStatement = Payrex::billingStatements()->finalize($billingStatement);
Payrex::billingStatements()->send($billingStatement);
```

- `$billingStatement->redirect()` sends the customer to the statement's page instead of emailing it.
- `BillingStatementPaid` arrives when the customer has paid, and `BillingStatementOverdue` when the due date has passed.
- When PayRex sent the email but the statement cannot be retrieved afterwards, `send()` throws an `UnexpectedResponseException` that says so. Do not send it again.
