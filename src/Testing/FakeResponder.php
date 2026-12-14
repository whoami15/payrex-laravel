<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Support\NestedArray;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;

/**
 * Synthesizes realistic PayRex sample payloads for PayrexFake requests.
 *
 * @internal
 */
final class FakeResponder
{
    /**
     * The PayRex endpoints the fake answers, by the stub it answers them with.
     *
     * @var array<string, list<string>>
     */
    protected const array ENDPOINTS = [
        'payment_intent' => ['POST payment_intents', 'GET payment_intents/*', 'PUT payment_intents/*', 'POST payment_intents/*/attach', 'POST payment_intents/*/cancel', 'POST payment_intents/*/capture'],
        'payment' => ['GET payments/*', 'PUT payments/*'],
        'refund' => ['POST refunds', 'PUT refunds/*'],
        'customer' => ['GET customers', 'POST customers', 'GET customers/*', 'PUT customers/*', 'DELETE customers/*'],
        'payment_method' => ['GET customers/*/payment_methods', 'DELETE customers/*/payment_methods/*'],
        'customer_session' => ['POST customer_sessions', 'GET customer_sessions/*'],
        'setup_intent' => ['POST setup_intents', 'GET setup_intents/*', 'POST setup_intents/*/cancel'],
        'checkout_session' => ['GET checkout_sessions', 'POST checkout_sessions', 'GET checkout_sessions/*', 'POST checkout_sessions/*/expire'],
        'billing_statement' => ['GET billing_statements', 'POST billing_statements', 'GET billing_statements/*', 'PUT billing_statements/*', 'DELETE billing_statements/*', 'POST billing_statements/*/finalize', 'POST billing_statements/*/void', 'POST billing_statements/*/mark_uncollectible', 'POST billing_statements/*/send'],
        'billing_statement_line_item' => ['POST billing_statement_line_items', 'PUT billing_statement_line_items/*', 'DELETE billing_statement_line_items/*'],
        'payout_transaction' => ['GET payouts/*/transactions'],
        'webhook' => ['GET webhooks', 'POST webhooks', 'GET webhooks/*', 'PUT webhooks/*', 'DELETE webhooks/*', 'POST webhooks/*/enable', 'POST webhooks/*/disable'],
    ];

    /**
     * Counter for generating unique IDs on POST create responses.
     */
    protected int $idSequence = 0;

    /**
     * Classify a PayRex API request into the kind of payload it returns, or null for unknown endpoints.
     *
     * Every second segment of a PayRex path is an ID, so a GET that does not end with one asks for a list.
     *
     * @return array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}|null
     */
    public function route(RecordedRequest $request): ?array
    {
        $segments = explode('/', $request->path);

        if (in_array('', $segments, true)) {
            return null;
        }

        $pattern = $segments;

        for ($index = 1; $index < count($segments); $index += 2) {
            $pattern[$index] = '*';
        }

        $endpoint = "{$request->method} ".implode('/', $pattern);

        foreach (self::ENDPOINTS as $stub => $endpoints) {
            if (! in_array($endpoint, $endpoints, true)) {
                continue;
            }

            return match (true) {
                $request->method === 'DELETE' => ['kind' => 'deleted', 'stub' => $stub, 'id' => $segments[count($segments) - 1]],
                $request->method === 'GET' && end($pattern) !== '*' => ['kind' => 'list', 'stub' => $stub, 'id' => null],
                default => ['kind' => 'single', 'stub' => $stub, 'id' => $segments[1] ?? null],
            };
        }

        return null;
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

        if ($route['id'] === null && ! isset($request->params['customer_id'])) {
            $payload = $this->withoutCustomer($payload);
        }

        foreach ($request->params as $key => $value) {
            if ($key === 'amount' && $request->is('POST', 'payment_intents/*/capture')) {
                continue;
            }

            if ($key === 'line_items' && $route['stub'] === 'checkout_session' && $this->isListOfArrays($value)) {
                $payload = $this->withCheckoutLineItems($payload, $value);

                continue;
            }

            // PayRex answers some parameters in another shape, such as the components of a customer session
            if ($this->isListOfArrays($value) || $this->isListOfArrays($payload[$key] ?? null)) {
                continue;
            }

            if ($key === 'metadata' && is_array($value)) {
                $payload['metadata'] = FormEncoder::stringifyMetadata($value);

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

        if ($route['stub'] === 'checkout_session' && is_array($payload['payment_intent'] ?? null)) {
            $payload['payment_intent'] = $this->withSessionValues($payload['payment_intent'], $payload, $request->params);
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

        if (array_key_exists('data', $override)) {
            $merged = array_replace($payload, $override);

            if (is_array($override['data']) && array_is_list($override['data'])) {
                $merged['data'] = array_map(
                    fn (mixed $item): mixed => is_array($item) ? $this->listItem($route['stub'], $item) : $item,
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
                fn (array $item): array => $this->listItem($route['stub'], $item),
                array_values(array_filter($items, is_array(...))),
            );

            return $payload;
        }

        $payload['data'] = [$this->listItem($route['stub'], $items)];

        return $payload;
    }

    /**
     * Build a list item with an ID of its own, merging the configured attributes over the sample.
     *
     * @param  array<array-key, mixed>  $attributes
     * @return array<array-key, mixed>
     */
    protected function listItem(string $stubName, array $attributes): array
    {
        $stub = Stub::withFreshTimestamps($stubName, Stub::load($stubName));

        return $this->applySingleOverride($this->withGeneratedId($stub), $stubName, $attributes);
    }

    /**
     * Apply a single-resource override with derived ID sync and what a succeeded or awaiting_capture payment intent carries.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    protected function applySingleOverride(array $payload, string $stubName, array $override): array
    {
        $previousId = is_string($payload['id'] ?? null) ? $payload['id'] : null;
        $merged = NestedArray::merge($payload, $override);

        if ($previousId !== null && is_string($override['id'] ?? null) && $override['id'] !== $previousId) {
            $merged = Stub::syncDerivedIdentifiers($merged, $previousId, $override['id'], $override);
        }

        if ($stubName === 'payment_intent' && ($override['status'] ?? null) === 'succeeded') {
            return NestedArray::merge(array_replace($merged, Stub::succeededPaymentIntent($merged)), $override);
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
     * Assign a unique deterministic ID to a created resource or list item so several never collide on unique DB columns.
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
     * Give the payment intent of a checkout session the sent values that PayRex copies to it.
     *
     * @param  array<array-key, mixed>  $paymentIntent
     * @param  array<array-key, mixed>  $session
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     */
    protected function withSessionValues(array $paymentIntent, array $session, array $params): array
    {
        $sent = array_intersect_key($session, $params);
        $copied = Arr::only($sent, ['currency', 'metadata', 'payment_methods']);

        return $this->withRelatedId(array_replace($paymentIntent, $copied), 'customer_id', $params['customer_id'] ?? null);
    }

    /**
     * Clear the sample's customer, because PayRex answers null when a request to create something sent none.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    protected function withoutCustomer(array $payload): array
    {
        foreach (['customer', 'customer_id', 'payment_intent.customer'] as $key) {
            if (Arr::has($payload, $key)) {
                Arr::set($payload, $key, null);
            }
        }

        return $payload;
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
            $request->is('POST', 'payment_intents/*/capture') => Stub::succeededPaymentIntent(['amount_received' => $request->params['amount'] ?? null] + $payload),
            $request->is('POST', 'checkout_sessions/*/expire') => ['status' => 'expired'],
            $request->is('POST', 'billing_statements') => [
                'status' => 'draft',
                'amount' => 0,
                'line_items' => [],
                'due_at' => 0,
                'finalized_at' => 0,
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
