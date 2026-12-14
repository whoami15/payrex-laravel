<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Http\Controllers;

use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\WebhookFailed;
use LegionHQ\LaravelPayrex\Events\WebhookProcessed;
use LegionHQ\LaravelPayrex\Jobs\ProcessWebhook;
use Throwable;

final class WebhookController
{
    public const int DEFAULT_DEDUPLICATION_TTL = 4 * 24 * 60 * 60;

    public const int DEFAULT_PROCESSING_TTL = 5 * 60;

    public const string PROCESSING = 'processing';

    public const string HANDLED = 'handled';

    /**
     * Create a new webhook controller instance.
     *
     * @param  class-string<ProcessWebhook>  $jobClass
     */
    public function __construct(
        protected readonly ?Repository $cache = null,
        protected readonly bool $deduplicate = true,
        protected readonly int $deduplicationTtl = self::DEFAULT_DEDUPLICATION_TTL,
        protected readonly int $processingTtl = self::DEFAULT_PROCESSING_TTL,
        protected readonly bool|string|null $queue = null,
        protected readonly ?string $queueConnection = null,
        protected readonly ?string $cacheStore = null,
        protected readonly string $jobClass = ProcessWebhook::class,
        protected readonly ?Dispatcher $dispatcher = null,
    ) {}

    /**
     * Build the cache marker value for an in-flight webhook delivery.
     *
     * @internal Shared with ProcessWebhook for per-dispatch ownership checks.
     */
    public static function processingMarker(?string $token = null): string
    {
        return $token !== null && $token !== ''
            ? self::PROCESSING.':'.$token
            : self::PROCESSING;
    }

    /**
     * Handle an incoming PayRex webhook request.
     *
     * An event is marked as being processed while its listeners run and as
     * handled only once they finish. If the process dies in between, the
     * short-lived processing mark expires and PayRex's retry is handled.
     */
    public function __invoke(Request $request): Response
    {
        $rawBody = $request->getContent();

        if (trim($rawBody) === '') {
            return new Response('Empty webhook payload', 400);
        }

        $payload = json_decode($rawBody, true);

        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($payload)) {
            return new Response('Malformed webhook payload', 400);
        }

        if (! PayrexEvent::isValidWebhookPayload($payload)) {
            return new Response('Malformed webhook payload', 400);
        }

        $key = $this->deduplicationKey($payload);
        $token = $key !== null ? bin2hex(random_bytes(8)) : null;

        if ($key !== null && $this->cache !== null) {
            $claimResponse = $this->claimProcessingSlot($this->cache, $key, self::processingMarker($token));

            if ($claimResponse !== null) {
                return $claimResponse;
            }
        }

        if ($this->shouldQueue()) {
            return $this->dispatchQueued($payload, $key, $token);
        }

        try {
            PayrexEvent::dispatchWebhook($payload);
        } catch (Throwable $exception) {
            if ($key !== null && $this->cache !== null) {
                $this->cache->forget($key);
            }

            rescue(static fn (): mixed => WebhookFailed::dispatch($payload, $exception));

            throw $exception;
        }

        if ($key !== null && $this->cache !== null) {
            $this->cache->put($key, self::HANDLED, $this->deduplicationTtl);
        }

        WebhookProcessed::dispatch($payload);

        return new Response('Webhook handled', 200);
    }

    /**
     * Claim the deduplication slot for this delivery, returning an early HTTP response when already handled or in-flight.
     *
     * Fails open when the underlying cache store cannot persist values (for example Laravel's NullStore)
     * rather than returning 409 indefinitely for every webhook delivery.
     */
    protected function claimProcessingSlot(Repository $cache, string $key, string $marker): ?Response
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            if ($cache->add($key, $marker, $this->processingTtl)) {
                return null;
            }

            $existing = $this->responseForExistingState($cache->get($key));

            if ($existing !== null) {
                return $existing;
            }
        }

        // Cache store cannot persist keys (e.g. NullStore); fail open instead of returning 409 forever.
        return null;
    }

    /**
     * Map an existing non-null cache state to its HTTP response, or null when no state is stored.
     */
    protected function responseForExistingState(mixed $state): ?Response
    {
        if ($state === self::HANDLED) {
            return new Response('Webhook already handled', 200);
        }

        if ($state !== null) {
            return new Response('Webhook is still being handled', 409);
        }

        return null;
    }

    /**
     * Determine whether webhook processing should be dispatched to a queue.
     */
    protected function shouldQueue(): bool
    {
        if (is_bool($this->queue)) {
            return $this->queue;
        }

        return is_string($this->queue) && trim($this->queue) !== '';
    }

    /**
     * Dispatch the webhook to the configured queue job and acknowledge receipt immediately.
     *
     * Dispatches synchronously through the bus dispatcher (not PendingDispatch::__destruct)
     * so broker failures happen inside the try block and release the deduplication lock.
     *
     * @param  array<array-key, mixed>  $payload
     */
    protected function dispatchQueued(array $payload, ?string $key, ?string $token): Response
    {
        try {
            $job = new $this->jobClass(
                payload: $payload,
                deduplicationKey: $key,
                cacheStore: $this->cacheStore,
                deduplicationTtl: $this->deduplicationTtl,
                processingTtl: $this->processingTtl,
                processingToken: $token,
            );

            if (is_string($this->queue) && trim($this->queue) !== '') {
                $job->onQueue(trim($this->queue));
            }

            $queueConnection = $this->queueConnection !== null ? trim($this->queueConnection) : '';

            if ($queueConnection !== '') {
                $job->onConnection($queueConnection);
            }

            ($this->dispatcher ?? app(Dispatcher::class))->dispatch($job);
        } catch (Throwable $exception) {
            if ($key !== null && $this->cache !== null) {
                $this->cache->forget($key);
            }

            throw $exception;
        }

        return new Response('Webhook queued', 200);
    }

    /**
     * Get the cache key that tracks the event, or null when the event is not deduplicated.
     *
     * @param  array<array-key, mixed>  $payload
     */
    protected function deduplicationKey(array $payload): ?string
    {
        if (! $this->deduplicate || $this->cache === null) {
            return null;
        }

        $eventId = $payload['id'] ?? null;

        if (! is_string($eventId)) {
            return null;
        }

        $eventId = trim($eventId);

        if ($eventId === '') {
            return null;
        }

        return "payrex:webhook:{$eventId}";
    }
}
