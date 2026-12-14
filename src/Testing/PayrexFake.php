<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Enums\ErrorCode;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Transport\FormEncoder;
use LegionHQ\LaravelPayrex\Transport\RequestGuard;
use LegionHQ\LaravelPayrex\Transport\Transport;
use LogicException;
use OutOfBoundsException;
use PHPUnit\Framework\Assert;
use Throwable;

final class PayrexFake implements Transport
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

    /** @var array<string, string> */
    protected const array SUB_COLLECTIONS = [
        'payment_methods' => 'payment_method',
        'transactions' => 'payout_transaction',
    ];

    /** @var list<RecordedRequest> */
    protected array $recorded = [];

    /**
     * The fake that records the requests of a copy made by withSecretKey().
     */
    protected ?PayrexFake $root = null;

    /**
     * The key given to withSecretKey(), or null for the configured key.
     */
    protected ?string $secretKey = null;

    /**
     * Create a new PayRex fake instance.
     *
     * @param  array<string, array<array-key, mixed>|(Closure(RecordedRequest): (array<array-key, mixed>|Throwable|null))|Throwable|null>  $responses
     */
    public function __construct(
        protected array $responses = [],
    ) {}

    /**
     * Create a copy that answers like this fake and records its requests here, marked with the given secret key.
     */
    public function withSecretKey(string $secretKey): self
    {
        if ($secretKey === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        $fake = new self($this->responses);
        $fake->root = $this->root ?? $this;
        $fake->secretKey = $secretKey;

        return $fake;
    }

    /**
     * Record the request and answer it with a realistic payload.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $uri, array $params = []): array
    {
        RequestGuard::path($uri);

        [$path, $query] = array_pad(explode('?', $uri, 2), 2, '');

        $request = new RecordedRequest(
            RequestGuard::method($method),
            ltrim($path, '/'),
            FormEncoder::normalize([...$this->queryParameters($query), ...$params]),
            $this->secretKey,
        );

        $recorder = $this->root ?? $this;
        $recorder->recorded[] = $request;

        $override = $this->resolveOverride($request);
        $route = $this->route($request);

        if ($route === null) {
            if ($override === null) {
                throw new LogicException("PayRex fake has no default response for [{$request->method} {$request->path}]. Pass one to Payrex::fake().");
            }

            return $override;
        }

        $payload = $this->defaultPayload($request, $route);

        if ($override === null) {
            return $payload;
        }

        return $this->applyOverride($payload, $route, $override);
    }

    /**
     * Create the exception PayRex would return for an error response.
     */
    public static function error(int $statusCode, ErrorCode|string $code, string $detail, ?string $parameter = null): PayrexApiException
    {
        $error = [
            'code' => $code instanceof ErrorCode ? $code->value : $code,
            'detail' => $detail,
        ];

        if ($parameter !== null) {
            $error['parameter'] = $parameter;
        }

        return PayrexApiException::create(['errors' => [$error]], $statusCode);
    }

    /**
     * Answer a route with each of the given responses in turn, such as an intent that is processing and then succeeded.
     *
     * Each response is what an override can be: parameters merged over the
     * default payload, an exception to throw, or null for the default
     * payload. A request after the last response fails, as with
     * Http::sequence(), so a test notices a call it did not expect.
     *
     * @param  array<array-key, mixed>|Throwable|null  ...$responses
     * @return Closure(RecordedRequest): (array<array-key, mixed>|Throwable|null)
     */
    public static function sequence(array|Throwable|null ...$responses): Closure
    {
        $responses = array_values($responses);
        $position = 0;

        return function (RecordedRequest $request) use ($responses, &$position): array|Throwable|null {
            if (! array_key_exists($position, $responses)) {
                $count = count($responses);

                throw new OutOfBoundsException("The PayRex fake sequence for [{$request->method} {$request->path}] has no response left: it had {$count}.");
            }

            return $responses[$position++];
        };
    }

    /**
     * Get the recorded requests, optionally filtered by the given callback.
     *
     * @param  (Closure(RecordedRequest): bool)|null  $callback
     * @return list<RecordedRequest>
     */
    public function recorded(?Closure $callback = null): array
    {
        $recorded = ($this->root ?? $this)->recorded;

        if ($callback === null) {
            return $recorded;
        }

        return array_values(array_filter($recorded, $callback));
    }

    /**
     * Assert that a request was sent: one the callback accepts, or one matching a key such as "POST payment_intents", with the given parameters.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Parameters the request must have been sent with; see RecordedRequest::hasParams()
     */
    public function assertSent(Closure|string $request, array $params = []): void
    {
        Assert::assertTrue(
            $this->recorded($this->matcher($request, $params)) !== [],
            "{$this->describeExpectation('An expected PayRex request was not sent', $request, $params)}\n{$this->describeRecorded()}",
        );
    }

    /**
     * Assert that a request was sent: one the callback accepts, or one matching a key such as "POST refunds", with exactly the given parameters and no others.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Every parameter the request must have been sent with; see RecordedRequest::hasExactParams()
     */
    public function assertSentExactly(Closure|string $request, array $params): void
    {
        Assert::assertTrue(
            $this->recorded($this->matcher($request, $params, exactly: true)) !== [],
            "{$this->describeExpectation('An expected PayRex request was not sent', $request, $params, exactly: true)}\n{$this->describeRecorded()}",
        );
    }

    /**
     * Assert that no request was sent that the callback accepts, or that matches a key such as "POST refunds" with the given parameters.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params  Parameters that make a request count; see RecordedRequest::hasParams()
     */
    public function assertNotSent(Closure|string $request, array $params = []): void
    {
        Assert::assertTrue(
            $this->recorded($this->matcher($request, $params)) === [],
            "{$this->describeExpectation('An unexpected PayRex request was sent', $request, $params)}\n{$this->describeRecorded()}",
        );
    }

    /**
     * Assert that no requests were sent.
     */
    public function assertNothingSent(): void
    {
        Assert::assertTrue($this->recorded() === [], "PayRex requests were sent unexpectedly.\n{$this->describeRecorded()}");
    }

    /**
     * Assert that the given number of requests were sent.
     */
    public function assertSentCount(int $count): void
    {
        $actual = count($this->recorded());

        Assert::assertSame($count, $actual, "Expected {$count} PayRex requests, {$actual} were sent.\n{$this->describeRecorded()}");
    }

    /**
     * Build the filter for a callback or a request key, combined with the expected parameters: some of them, or exactly them.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params
     * @return Closure(RecordedRequest): bool
     */
    protected function matcher(Closure|string $request, array $params, bool $exactly = false): Closure
    {
        return function (RecordedRequest $recorded) use ($request, $params, $exactly): bool {
            $matches = is_string($request)
                ? $this->keyMatches($request, $recorded)
                : $request($recorded);

            if (! $matches) {
                return false;
            }

            return $exactly
                ? $recorded->hasExactParams($params)
                : $recorded->hasParams($params);
        };
    }

    /**
     * Describe the request an assertion looked for.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params
     */
    protected function describeExpectation(string $message, Closure|string $request, array $params, bool $exactly = false): string
    {
        if (! is_string($request)) {
            return "{$message}.";
        }

        if ($exactly) {
            return $params === []
                ? "{$message}: [{$request}] with no parameters."
                : "{$message}: [{$request}] with exactly {$this->encodeForMessage($params)}.";
        }

        if ($params === []) {
            return "{$message}: [{$request}].";
        }

        return "{$message}: [{$request}] with {$this->encodeForMessage($params)}.";
    }

    /**
     * List the recorded requests, one per line, for an assertion failure message.
     */
    protected function describeRecorded(): string
    {
        $recorded = $this->recorded();

        if ($recorded === []) {
            return 'No PayRex requests were sent.';
        }

        $lines = array_map(function (RecordedRequest $request): string {
            $line = "  {$request->method} {$request->path} {$this->encodeForMessage($request->params)}";

            return $request->secretKey === null ? $line : "{$line} (sent with another secret key)";
        }, $recorded);

        $sentRequests = implode("\n", $lines);

        return "Sent PayRex requests:\n{$sentRequests}";
    }

    /**
     * Encode parameters as JSON for an assertion failure message.
     *
     * @param  array<array-key, mixed>  $params
     */
    protected function encodeForMessage(array $params): string
    {
        $json = json_encode(FormEncoder::normalize($params), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);

        return $json === false ? '' : $json;
    }

    /**
     * Read the parameters of a query string given in the request URI.
     *
     * @return array<string, mixed>
     */
    protected function queryParameters(string $query): array
    {
        parse_str($query, $parsed);

        $parameters = [];

        foreach ($parsed as $key => $value) {
            $parameters[(string) $key] = $value;
        }

        return $parameters;
    }

    /**
     * Find the configured response for the request, throwing it when it is an exception.
     *
     * @return array<array-key, mixed>|null
     */
    protected function resolveOverride(RecordedRequest $request): ?array
    {
        foreach ($this->responses as $key => $response) {
            if (! $this->keyMatches($key, $request)) {
                continue;
            }

            if ($response instanceof Closure) {
                $response = $response($request);
            }

            if ($response instanceof Throwable) {
                throw $response;
            }

            if ($response === null) {
                return null;
            }

            if (! is_array($response)) { // @phpstan-ignore function.alreadyNarrowedType (the docblock is the contract; a test without static analysis can still return anything)
                throw new LogicException(sprintf(
                    'The PayRex fake response for [%s] must be an array, a Throwable or null (for the default payload); %s given.',
                    $key,
                    get_debug_type($response),
                ));
            }

            return $response;
        }

        return null;
    }

    /**
     * Determine if a response key ("<pattern>" or "<METHOD> <pattern>") matches the request.
     */
    protected function keyMatches(string $key, RecordedRequest $request): bool
    {
        if (preg_match('/^(GET|POST|PUT|DELETE)\s+(\S+)$/i', $key, $matches) === 1) {
            return $request->is($matches[1], $matches[2]);
        }

        return Str::is(ltrim($key, '/'), $request->path);
    }

    /**
     * Classify the request path into the kind of payload it returns.
     *
     * @return array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}|null
     */
    protected function route(RecordedRequest $request): ?array
    {
        $segments = explode('/', $request->path);
        $method = $request->method;
        $subCollection = self::SUB_COLLECTIONS[$segments[2] ?? ''] ?? null;

        if (count($segments) === 3) {
            if ($subCollection !== null) {
                return ['kind' => 'list', 'stub' => $subCollection, 'id' => null];
            }
        }

        if (count($segments) === 4) {
            if ($method === 'DELETE') {
                if ($subCollection !== null) {
                    return ['kind' => 'deleted', 'stub' => $subCollection, 'id' => $segments[3]];
                }
            }

            return null;
        }

        $stub = self::COLLECTIONS[$segments[0]] ?? null;

        if ($stub === null) {
            return null;
        }

        return match (true) {
            count($segments) === 1 && $method === 'GET' => ['kind' => 'list', 'stub' => $stub, 'id' => null],
            count($segments) === 1 && $method === 'POST' => ['kind' => 'single', 'stub' => $stub, 'id' => null],
            count($segments) === 2 && in_array($method, ['GET', 'PUT'], true) => ['kind' => 'single', 'stub' => $stub, 'id' => $segments[1]],
            count($segments) === 2 && $method === 'DELETE' => ['kind' => 'deleted', 'stub' => $stub, 'id' => $segments[1]],
            count($segments) === 3 => ['kind' => 'single', 'stub' => $stub, 'id' => $segments[1]],
            default => null,
        };
    }

    /**
     * Build the default payload for a routed request, echoing the parameters of a write.
     *
     * @param  array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}  $route
     * @return array<array-key, mixed>
     */
    protected function defaultPayload(RecordedRequest $request, array $route): array
    {
        $stub = Stub::load($route['stub']);

        if ($route['kind'] === 'list') {
            return ['resource' => 'list', 'has_more' => false, 'data' => [$stub]];
        }

        if ($route['kind'] === 'deleted') {
            return ['id' => $route['id'], 'resource' => $stub['resource'] ?? null, 'deleted' => true];
        }

        $payload = $route['id'] === null ? $stub : $this->withId($stub, $route['id']);

        if (! in_array($request->method, ['POST', 'PUT'], true)) {
            return $payload;
        }

        foreach ($request->params as $key => $value) {
            if ($this->isListOfArrays($value)) {
                continue;
            }

            if (array_key_exists($key, $payload)) {
                $payload[$key] = $value;
            }

            $payload = $this->withRelatedId($payload, (string) $key, $value);
        }

        return array_replace($payload, $this->actionAttributes($request, $payload));
    }

    /**
     * Give the nested object of a relation the ID a request sent for it, such as `customer` for `customer_id`.
     *
     * PayRex answers with the related resource the request named. Without
     * this the answer would keep the sample's ID, and code that checks who
     * a resource belongs to would fail under the fake. An object PayRex
     * sends without an ID (a checkout session's customer) is left alone,
     * so the fake adds no field the real answer lacks.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<array-key, mixed>
     */
    protected function withRelatedId(array $payload, string $key, mixed $value): array
    {
        if (! str_ends_with($key, '_id')) {
            return $payload;
        }

        if (! is_string($value)) {
            return $payload;
        }

        $relation = Str::beforeLast($key, '_id');
        $related = $payload[$relation] ?? null;

        if (! is_array($related)) {
            return $payload;
        }

        if (! array_key_exists('id', $related)) {
            return $payload;
        }

        $payload[$relation] = array_replace($related, ['id' => $value]);

        return $payload;
    }

    /**
     * Get the attributes PayRex changes when the action of a request succeeds.
     *
     * Without them a canceled intent would come back awaiting a payment method
     * and a voided statement still open. An override still wins over them.
     *
     * @param  array<array-key, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function actionAttributes(RecordedRequest $request, array $payload): array
    {
        return match (true) {
            $request->is('POST', 'payment_intents/*/cancel'),
            $request->is('POST', 'setup_intents/*/cancel') => ['status' => 'canceled'],
            $request->is('POST', 'payment_intents/*/capture') => ['status' => 'succeeded', 'amount_received' => $payload['amount'] ?? null],
            $request->is('POST', 'checkout_sessions/*/expire') => ['status' => 'expired'],
            $request->is('POST', 'billing_statements') => ['status' => 'draft', 'due_at' => 0, 'finalized_at' => 0, 'payment_intent' => null],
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
     * Give a sample payload the requested ID, with a client secret that belongs to that ID.
     *
     * @param  array<array-key, mixed>  $stub
     * @return array<array-key, mixed>
     */
    protected function withId(array $stub, string $id): array
    {
        $payload = array_replace($stub, ['id' => $id]);
        $stubId = $stub['id'] ?? null;
        $clientSecret = $stub['client_secret'] ?? null;

        if (! is_string($stubId)) {
            return $payload;
        }

        if (! is_string($clientSecret)) {
            return $payload;
        }

        if (! str_starts_with($clientSecret, "{$stubId}_secret_")) {
            return $payload;
        }

        $payload['client_secret'] = Str::replaceStart($stubId, $id, $clientSecret);

        return $payload;
    }

    /**
     * Merge a configured response over the default payload.
     *
     * For a list, a response with a `data` key replaces the whole list, a
     * list of arrays gives the items, and anything else is merged over the
     * one item. `has_more` sets the flag of the list in either case: no
     * PayRex resource has that attribute.
     *
     * @param  array<array-key, mixed>  $payload
     * @param  array{kind: 'single'|'deleted'|'list', stub: string, id: string|null}  $route
     * @param  array<array-key, mixed>  $override
     * @return array<array-key, mixed>
     */
    protected function applyOverride(array $payload, array $route, array $override): array
    {
        if ($route['kind'] !== 'list') {
            return array_replace($payload, $override);
        }

        if (array_key_exists('data', $override)) {
            return array_replace($payload, $override);
        }

        $stub = Stub::load($route['stub']);
        $items = Arr::except($override, 'has_more');

        if (array_key_exists('has_more', $override)) {
            $payload['has_more'] = $override['has_more'];
        }

        if (array_is_list($override) || ($items !== [] && array_is_list($items))) {
            $payload['data'] = array_map(
                fn (array $item): array => array_replace($stub, $item),
                array_values(array_filter($items, is_array(...))),
            );

            return $payload;
        }

        $payload['data'] = [array_replace($stub, $items)];

        return $payload;
    }

    /**
     * Determine if a parameter is a non-empty list whose members are all arrays.
     */
    protected function isListOfArrays(mixed $value): bool
    {
        if (! is_array($value)) {
            return false;
        }

        if ($value === []) {
            return false;
        }

        if (! array_is_list($value)) {
            return false;
        }

        return array_filter($value, is_array(...)) === $value;
    }
}
