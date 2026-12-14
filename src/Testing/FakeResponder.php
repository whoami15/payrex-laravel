<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * Synthesizes realistic PayRex sample payloads for PayrexFake requests.
 *
 * @internal
 */
final class FakeResponder
{
    /** @var array<string, string> */
    protected const array COLLECTIONS = [
        'payment_intents' => 'payment_intent',
        'payments' => 'payment',
        'refunds' => 'refund',
        'customers' => 'customer',
        'customer_sessions' => 'customer_session',
        'setup_intents' => 'setup_intent',
        'checkout_sessions' => 'checkout_session',
        'billing_statements' => 'billing_statement',
        'billing_statement_line_items' => 'billing_statement_line_item',
        'webhooks' => 'webhook',
    ];

    /** @var list<string> */
    protected const array LISTABLE_COLLECTIONS = [
        'customers',
        'checkout_sessions',
        'billing_statements',
        'webhooks',
    ];

    /** @var list<string> */
    protected const array CREATABLE_COLLECTIONS = [
        'payment_intents',
        'refunds',
        'customers',
        'customer_sessions',
        'setup_intents',
        'checkout_sessions',
        'billing_statements',
        'billing_statement_line_items',
        'webhooks',
    ];

    /** @var list<string> */
    protected const array RETRIEVABLE_COLLECTIONS = [
        'payment_intents',
        'payments',
        'customers',
        'customer_sessions',
        'setup_intents',
        'checkout_sessions',
        'billing_statements',
        'billing_statement_line_items',
        'webhooks',
    ];

    /** @var list<string> */
    protected const array UPDATABLE_COLLECTIONS = [
        'payment_intents',
        'payments',
        'refunds',
        'customers',
        'billing_statements',
        'billing_statement_line_items',
        'webhooks',
    ];

    /** @var list<string> */
    protected const array DELETABLE_COLLECTIONS = [
        'customers',
        'billing_statements',
        'billing_statement_line_items',
        'webhooks',
    ];

    /** @var array<string, list<string>> */
    protected const array POST_ACTIONS = [
        'payment_intents' => ['attach', 'cancel', 'capture'],
        'setup_intents' => ['cancel'],
        'checkout_sessions' => ['expire'],
        'billing_statements' => ['finalize', 'void', 'mark_uncollectible', 'send'],
        'webhooks' => ['enable', 'disable'],
    ];

    /**
     * Counter for generating unique IDs on POST create responses.
     */
    protected int $idSequence = 0;

    /**
     * Classify a PayRex API request path into the kind of payload it returns, or null for unknown endpoints.
     *
     * @return array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}|null
     */
    public function route(RecordedRequest $request): ?array
    {
        $segments = explode('/', $request->path);

        if (in_array('', $segments, true)) {
            return null;
        }

        $method = $request->method;
        $count = count($segments);

        if ($count === 3 && $method === 'GET') {
            return match (true) {
                $segments[0] === 'customers' && $segments[2] === 'payment_methods' => [
                    'kind' => 'list',
                    'stub' => 'payment_method',
                    'id' => null,
                ],
                $segments[0] === 'payouts' && $segments[2] === 'transactions' => [
                    'kind' => 'list',
                    'stub' => 'payout_transaction',
                    'id' => null,
                ],
                default => null,
            };
        }

        if ($count === 4) {
            if ($method === 'DELETE' && $segments[0] === 'customers' && $segments[2] === 'payment_methods') {
                return ['kind' => 'deleted', 'stub' => 'payment_method', 'id' => $segments[3]];
            }

            return null;
        }

        $collection = $segments[0];
        $stub = self::COLLECTIONS[$collection] ?? null;

        if ($stub === null) {
            return null;
        }

        return match (true) {
            $count === 1 && $method === 'GET' && in_array($collection, self::LISTABLE_COLLECTIONS, true) => [
                'kind' => 'list',
                'stub' => $stub,
                'id' => null,
            ],
            $count === 1 && $method === 'POST' && in_array($collection, self::CREATABLE_COLLECTIONS, true) => [
                'kind' => 'single',
                'stub' => $stub,
                'id' => null,
            ],
            $count === 2 && $method === 'GET' && in_array($collection, self::RETRIEVABLE_COLLECTIONS, true) => [
                'kind' => 'single',
                'stub' => $stub,
                'id' => $segments[1],
            ],
            $count === 2 && $method === 'PUT' && in_array($collection, self::UPDATABLE_COLLECTIONS, true) => [
                'kind' => 'single',
                'stub' => $stub,
                'id' => $segments[1],
            ],
            $count === 2 && $method === 'DELETE' && in_array($collection, self::DELETABLE_COLLECTIONS, true) => [
                'kind' => 'deleted',
                'stub' => $stub,
                'id' => $segments[1],
            ],
            $count === 3 && $method === 'POST' && in_array($segments[2], self::POST_ACTIONS[$collection] ?? [], true) => [
                'kind' => 'single',
                'stub' => $stub,
                'id' => $segments[1],
            ],
            default => null,
        };
    }

    /**
     * Build the default payload for a routed request, echoing the parameters of a write.
     *
     * @param  array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}  $route
     * @return array<array-key, mixed>
     */
    public function defaultPayload(RecordedRequest $request, array $route): array
    {
        $stub = Stub::withFreshTimestamps($route['stub'], Stub::load($route['stub']));

        if ($route['kind'] === 'list') {
            return ['resource' => 'list', 'has_more' => false, 'data' => [$stub]];
        }

        if ($route['kind'] === 'deleted') {
            return ['id' => $route['id'], 'resource' => $stub['resource'] ?? null, 'deleted' => true];
        }

        $payload = $route['id'] === null
            ? ($request->method === 'POST' ? $this->withGeneratedId($stub) : $stub)
            : $this->withId($stub, $route['id']);

        if (! in_array($request->method, ['POST', 'PUT'], true)) {
            return $payload;
        }

        foreach ($request->params as $key => $value) {
            if ($key === 'line_items' && $route['stub'] === 'checkout_session' && $this->isListOfArrays($value)) {
                $payload = $this->withCheckoutLineItems($payload, $value);

                continue;
            }

            if ($key === 'components' && $route['stub'] === 'customer_session' && is_array($value) && ! array_is_list($value)) {
                $payload = $this->withCustomerSessionComponents($payload, $value);

                continue;
            }

            if ($this->isListOfArrays($value)) {
                continue;
            }

            if ($key === 'metadata' && is_array($value)) {
                $payload['metadata'] = $this->stringifyMetadata($value);

                continue;
            }

            if ($key === 'billing_details' && $route['stub'] === 'customer' && is_array($value)) {
                $payload['billing'] = $value;

                continue;
            }

            if (array_key_exists($key, $payload)) {
                $payload[$key] = $value;
            }

            $payload = $this->withRelatedId($payload, (string) $key, $value);
        }

        if ($route['stub'] === 'checkout_session') {
            $payload = $this->syncCheckoutPaymentIntent($payload, $request->params);
        }

        return array_replace($payload, $this->actionAttributes($request, $payload));
    }

    /**
     * Merge a configured response over the default payload.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}  $route
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    public function applyOverride(array $payload, array $route, array $override): array
    {
        if ($route['kind'] !== 'list') {
            return $this->applySingleOverride($payload, $route['stub'], $override);
        }

        $stub = Stub::withFreshTimestamps($route['stub'], Stub::load($route['stub']));

        if (array_key_exists('data', $override)) {
            $merged = array_replace($payload, $override);

            if (is_array($override['data']) && array_is_list($override['data'])) {
                $merged['data'] = array_map(
                    fn (mixed $item): mixed => is_array($item)
                        ? $this->applySingleOverride($stub, $route['stub'], $item)
                        : $item,
                    $override['data'],
                );
            }

            return $merged;
        }

        $items = Arr::except($override, 'has_more');

        if (array_key_exists('has_more', $override)) {
            $payload['has_more'] = $override['has_more'];
        }

        if (array_is_list($override) || ($items !== [] && array_is_list($items))) {
            $payload['data'] = array_map(
                fn (array $item): array => $this->applySingleOverride($stub, $route['stub'], $item),
                array_values(array_filter($items, is_array(...))),
            );

            return $payload;
        }

        $payload['data'] = [$this->applySingleOverride($stub, $route['stub'], $items)];

        return $payload;
    }

    /**
     * Apply a single-resource override with derived ID sync and payment-intent awaiting_capture consistency.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    protected function applySingleOverride(array $payload, string $stubName, array $override): array
    {
        $previousId = is_string($payload['id'] ?? null) ? $payload['id'] : null;
        $merged = Stub::mergeOverride($payload, $override);

        if ($previousId !== null && is_string($override['id'] ?? null) && $override['id'] !== $previousId) {
            $merged = Stub::syncDerivedIdentifiers($merged, $previousId, $override['id'], $override);
        }

        if (
            $stubName === 'payment_intent'
            && ($merged['status'] ?? null) === 'awaiting_capture'
        ) {
            if (! array_key_exists('capture_before_at', $override)) {
                $merged['capture_before_at'] = CarbonImmutable::now()->addDays(7)->getTimestamp();
            }

            if (! array_key_exists('amount_capturable', $override)) {
                $merged['amount_capturable'] = $merged['amount'] ?? 0;
            }
        }

        return $merged;
    }

    /**
     * Assign a unique deterministic ID to a newly created stub resource so multiple creates never collide on unique DB columns.
     *
     * @param  array<array-key, mixed>  $stub
     * @return array<array-key, mixed>
     */
    protected function withGeneratedId(array $stub): array
    {
        $stubId = $stub['id'] ?? null;

        if (! is_string($stubId)) {
            return $stub;
        }

        $number = ++$this->idSequence;
        $id = str_contains($stubId, '_xxxxx')
            ? Str::replaceLast('_xxxxx', "_fake_{$number}", $stubId)
            : "{$stubId}_{$number}";

        $payload = $this->withId($stub, $id);

        if (is_array($payload['payment_intent'] ?? null) && is_string($payload['payment_intent']['id'] ?? null)) {
            $nestedId = str_contains($payload['payment_intent']['id'], '_xxxxx')
                ? Str::replaceLast('_xxxxx', "_fake_{$number}", $payload['payment_intent']['id'])
                : "{$payload['payment_intent']['id']}_{$number}";

            $payload['payment_intent'] = $this->withId($payload['payment_intent'], $nestedId);
        }

        return $payload;
    }

    /**
     * Echo sent checkout session line items with unique IDs and update the nested payment intent amount.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  list<array<array-key, mixed>>  $lineItems
     * @return array<array-key, mixed>
     */
    protected function withCheckoutLineItems(array $payload, array $lineItems): array
    {
        $hydrated = [];
        $total = 0;

        foreach ($lineItems as $item) {
            $itemNumber = ++$this->idSequence;
            $amount = is_numeric($item['amount'] ?? null) ? (int) $item['amount'] : 0;
            $quantity = is_numeric($item['quantity'] ?? null) ? (int) $item['quantity'] : 1;
            $total += $amount * $quantity;

            $hydrated[] = [
                'id' => "cs_li_fake_{$itemNumber}",
                'resource' => 'checkout_session_line_item',
                'name' => $item['name'] ?? null,
                'amount' => $amount,
                'quantity' => $quantity,
                'description' => $item['description'] ?? null,
                'image' => $item['image'] ?? null,
            ];
        }

        $payload['line_items'] = $hydrated;

        if (is_array($payload['payment_intent'] ?? null)) {
            $payload['payment_intent'] = array_replace($payload['payment_intent'], ['amount' => $total]);
        }

        return $payload;
    }

    /**
     * Expand the POST /customer_sessions components map into PayRex's response component list shape.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array<array-key, mixed>  $components
     * @return array<array-key, mixed>
     */
    protected function withCustomerSessionComponents(array $payload, array $components): array
    {
        $entries = [];

        if (is_array($payload['components'] ?? null)) {
            foreach ($payload['components'] as $existing) {
                if (
                    is_array($existing)
                    && is_string($existing['component'] ?? null)
                    && is_string($existing['feature'] ?? null)
                ) {
                    $entries["{$existing['component']}:{$existing['feature']}"] = $existing;
                }
            }
        }

        foreach ($components as $component => $features) {
            if (! is_string($component) || ! is_array($features)) {
                continue;
            }

            foreach ($features as $feature => $state) {
                if (! is_string($feature) || ! is_scalar($state)) {
                    continue;
                }

                $entries["{$component}:{$feature}"] = [
                    'component' => $component,
                    'feature' => $feature,
                    'value' => FormEncoder::stringify($state),
                ];
            }
        }

        $payload['components'] = array_values($entries);

        return $payload;
    }

    /**
     * Propagate echoed checkout session attributes (currency, metadata, payment_methods, customer_id) to its nested payment_intent.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     */
    protected function syncCheckoutPaymentIntent(array $payload, array $params): array
    {
        if (! is_array($payload['payment_intent'] ?? null)) {
            return $payload;
        }

        $paymentIntent = $payload['payment_intent'];

        if (array_key_exists('currency', $params) && is_string($payload['currency'] ?? null)) {
            $paymentIntent['currency'] = $payload['currency'];
        }

        if (array_key_exists('metadata', $params) && is_array($payload['metadata'] ?? null)) {
            $paymentIntent['metadata'] = $payload['metadata'];
        }

        if (array_key_exists('payment_methods', $params) && is_array($payload['payment_methods'] ?? null)) {
            $paymentIntent['payment_methods'] = $payload['payment_methods'];
        }

        if (
            is_string($params['customer_id'] ?? null)
            && $params['customer_id'] !== ''
            && is_array($paymentIntent['customer'] ?? null)
            && array_key_exists('id', $paymentIntent['customer'])
        ) {
            $paymentIntent['customer'] = array_replace($paymentIntent['customer'], ['id' => $params['customer_id']]);
        }

        $payload['payment_intent'] = $paymentIntent;

        return $payload;
    }

    /**
     * Convert echoed metadata scalar values using FormEncoder's wire text format so booleans match real PayRex ("true"/"false").
     *
     * @param  array<array-key, mixed>  $metadata
     * @return array<string, string>
     */
    protected function stringifyMetadata(array $metadata): array
    {
        $stringified = [];

        foreach ($metadata as $key => $value) {
            if (is_scalar($value)) {
                $stringified[(string) $key] = FormEncoder::stringify($value);
            }
        }

        return $stringified;
    }

    /**
     * Give the nested object of a relation the ID a request sent for it, such as `customer` for `customer_id`.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    protected function withRelatedId(array $payload, string $key, mixed $value): array
    {
        if (! str_ends_with($key, '_id') || ! is_string($value)) {
            return $payload;
        }

        $relation = Str::beforeLast($key, '_id');
        $related = $payload[$relation] ?? null;

        if (! is_array($related) || ! array_key_exists('id', $related)) {
            return $payload;
        }

        $payload[$relation] = array_replace($related, ['id' => $value]);

        return $payload;
    }

    /**
     * Get the attributes PayRex changes when the action of a request succeeds.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function actionAttributes(RecordedRequest $request, array $payload): array
    {
        return match (true) {
            $request->is('POST', 'payment_intents/*/attach') => ['status' => 'processing'],
            $request->is('POST', 'payment_intents/*/cancel'),
            $request->is('POST', 'setup_intents/*/cancel') => ['status' => 'canceled'],
            $request->is('POST', 'payment_intents/*/capture') => ['status' => 'succeeded', 'amount_received' => $payload['amount'] ?? null],
            $request->is('POST', 'checkout_sessions/*/expire') => ['status' => 'expired'],
            $request->is('POST', 'billing_statements') => [
                'status' => 'draft',
                'amount' => 0,
                'line_items' => [],
                'due_at' => 0,
                'finalized_at' => 0,
                'billing_statement_url' => null,
                'billing_statement_number' => null,
                'payment_intent' => null,
            ],
            $request->is('POST', 'billing_statements/*/finalize'),
            $request->is('POST', 'billing_statements/*/send') => ['status' => 'open'],
            $request->is('POST', 'billing_statements/*/void') => ['status' => 'void'],
            $request->is('POST', 'billing_statements/*/mark_uncollectible') => ['status' => 'uncollectible'],
            $request->is('POST', 'webhooks/*/enable') => ['status' => 'enabled'],
            $request->is('POST', 'webhooks/*/disable') => ['status' => 'disabled'],
            default => [],
        };
    }

    /**
     * Give a sample payload the requested ID, updating any derived client secret and hosted URLs.
     *
     * @param  array<array-key, mixed>  $stub
     * @return array<array-key, mixed>
     */
    protected function withId(array $stub, string $id): array
    {
        $payload = array_replace($stub, ['id' => $id]);
        $stubId = $stub['id'] ?? null;

        if (! is_string($stubId)) {
            return $payload;
        }

        return Stub::syncDerivedIdentifiers($payload, $stubId, $id);
    }

    /**
     * Determine if a parameter is a non-empty list whose members are all arrays.
     *
     * @phpstan-assert-if-true list<array<array-key, mixed>> $value
     */
    protected function isListOfArrays(mixed $value): bool
    {
        if (! is_array($value) || $value === [] || ! array_is_list($value)) {
            return false;
        }

        return array_filter($value, is_array(...)) === $value;
    }
}
