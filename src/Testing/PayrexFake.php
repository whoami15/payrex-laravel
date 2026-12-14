<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Testing;

use Closure;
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
use SensitiveParameter;
use Throwable;

final class PayrexFake implements Transport
{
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

    protected bool $testMode;

    protected FakeResponder $responder;

    /**
     * Create a new PayRex fake instance.
     *
     * @param  array<string, array<array-key, mixed>|(Closure(RecordedRequest): (array<array-key, mixed>|Throwable|null))|Throwable|null>  $responses
     */
    public function __construct(
        protected array $responses = [],
        protected bool $liveMode = false,
        ?bool $testMode = null,
        ?FakeResponder $responder = null,
    ) {
        $this->testMode = $testMode ?? ! $liveMode;
        $this->responder = $responder ?? new FakeResponder;
    }

    /**
     * Create a copy that answers like this fake and records its requests here, marked with the given secret key.
     */
    public function withSecretKey(#[SensitiveParameter] string $secretKey): self
    {
        if (trim($secretKey) === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        $trimmed = trim($secretKey);
        $fake = new self(
            responses: $this->responses,
            liveMode: str_starts_with($trimmed, 'sk_live_'),
            testMode: str_starts_with($trimmed, 'sk_test_'),
            responder: $this->responder,
        );
        $fake->root = $this->root ?? $this;
        $fake->secretKey = $trimmed;

        return $fake;
    }

    /**
     * Determine whether this fake transport is acting with a live-mode secret key.
     */
    public function isLiveMode(): bool
    {
        return $this->liveMode;
    }

    /**
     * Determine whether this fake transport is acting with a test-mode secret key.
     */
    public function isTestMode(): bool
    {
        return $this->testMode;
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

        $normalized = FormEncoder::normalize(array_replace($this->queryParameters($query), $params));
        FormEncoder::encodeNormalized($normalized);

        $request = new RecordedRequest(
            RequestGuard::method($method),
            ltrim($path, '/'),
            $normalized,
            $this->secretKey,
        );

        $recorder = $this->root ?? $this;
        $recorder->recorded[] = $request;

        $override = $this->resolveOverride($request);
        $route = $this->responder->route($request);

        if ($route === null) {
            if ($override === null) {
                throw new LogicException("PayRex fake has no default response for [{$request->method} {$request->path}]. Pass one to Payrex::fake().");
            }

            return $override;
        }

        $payload = $this->responder->defaultPayload($request, $route);

        if ($override === null) {
            return $payload;
        }

        return $this->responder->applyOverride($payload, $route, $override);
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
     * Assert that a matching request was sent exactly the given number of times.
     *
     * @param  (Closure(RecordedRequest): bool)|string  $request
     * @param  array<string, mixed>  $params
     */
    public function assertSentTimes(Closure|string $request, int $times, array $params = []): void
    {
        $actual = count($this->recorded($this->matcher($request, $params)));

        Assert::assertSame(
            $times,
            $actual,
            "{$this->describeExpectation("Expected {$times} matching PayRex requests, {$actual} were sent", $request, $params)}\n{$this->describeRecorded()}",
        );
    }

    /**
     * Assert that a request was sent using a specific secret key (via withSecretKey()).
     *
     * @param  (Closure(RecordedRequest): bool)|string|null  $request
     * @param  array<string, mixed>  $params
     */
    public function assertSentWithSecretKey(#[SensitiveParameter] string $secretKey, Closure|string|null $request = null, array $params = []): void
    {
        $trimmedSecretKey = trim($secretKey);

        $matches = $this->recorded(function (RecordedRequest $recorded) use ($trimmedSecretKey, $request, $params): bool {
            if ($recorded->secretKey !== $trimmedSecretKey) {
                return false;
            }

            if ($request === null) {
                return $recorded->hasParams($params);
            }

            return $this->matcher($request, $params)($recorded);
        });

        $message = $request !== null
            ? $this->describeExpectation('No PayRex request was sent with the expected secret key', $request, $params)
            : ($params === []
                ? 'No PayRex request was sent with the expected secret key.'
                : "No PayRex request was sent with the expected secret key and {$this->encodeForMessage($params)}.");

        Assert::assertTrue($matches !== [], "{$message}\n{$this->describeRecorded()}");
    }

    /**
     * Redact any tenant secret key from debug output such as var_dump() and dd().
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'liveMode' => $this->isLiveMode(),
            'secretKey' => $this->secretKey !== null && $this->secretKey !== '' ? '[REDACTED]' : null,
            'recordedCount' => count($this->recorded()),
        ];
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
}
