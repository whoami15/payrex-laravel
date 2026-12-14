# A PayRex Account per Tenant

```php
use LegionHQ\LaravelPayrex\Facades\Payrex;

$payrex = Payrex::withSecretKey($tenant->payrex_secret_key);

$paymentIntent = $payrex->paymentIntents()->create(10000);
```

- The `Payrex` facade itself still uses `PAYREX_SECRET_KEY`, so call the methods on the copy.
- In a queued job, pass the tenant, not the client, and call `Payrex::withSecretKey()` in `handle()`. The queue stores a job's properties, and PHP refuses to store a client, because it holds the secret key.
- On a model with `HasPayrexCustomer`, override `payrexClient()` to return the tenant's client, or run one operation with `$user->withPayrexClient($payrex, fn ($billable) => …)`.
- `$payrex->checkout()->forCustomer($user)` creates a missing customer in the tenant's account.
- For webhooks, give each tenant a route, and pick its secret per request with `VerifyWebhookSignature::resolveSecretUsing(fn (Request $request): string|array|null => …)`. Return `null` for an unknown tenant: the request is refused with a 403.
- Call `Context::add('tenant_id', $tenant->id)` in that callback. The listeners, queued ones included, read it with `Context::get('tenant_id')`.
