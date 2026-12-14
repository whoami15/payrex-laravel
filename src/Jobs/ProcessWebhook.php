<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Jobs;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Cache\CacheLock;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Queue\TimeoutExceededException;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\WebhookFailed;
use LegionHQ\LaravelPayrex\Events\WebhookProcessed;
use LegionHQ\LaravelPayrex\Http\Controllers\WebhookController;
use RuntimeException;
use Throwable;

class ProcessWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * The maximum number of attempts (including lock-contention releases) before the job fails permanently.
     */
    public int $tries = 10;

    /**
     * The maximum number of unhandled listener exceptions allowed before the job fails permanently.
     */
    public ?int $maxExceptions = 3;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 60;

    /**
     * The number of seconds to wait before retrying the job after an exception.
     *
     * @var list<int|DateTimeInterface>
     */
    public array $backoff = [10, 60];

    /**
     * Create a new webhook processing job instance.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public function __construct(
        public readonly array $payload,
        public readonly ?string $deduplicationKey = null,
        public readonly ?string $cacheStore = null,
        public readonly int $deduplicationTtl = WebhookController::DEFAULT_DEDUPLICATION_TTL,
        public readonly int $processingTtl = WebhookController::DEFAULT_PROCESSING_TTL,
        public readonly ?string $processingToken = null,
    ) {}

    /**
     * Get the display name shown in Laravel Horizon and queue monitors.
     */
    public function displayName(): string
    {
        $rawType = $this->payload['type'] ?? null;
        $type = is_string($rawType) ? trim($rawType) : '';

        return 'payrex:webhook:'.($type !== '' ? $type : 'unknown');
    }

    /**
     * Get the tags that should be assigned to the job in Laravel Horizon.
     *
     * @return list<string>
     */
    public function tags(): array
    {
        $tags = ['payrex', 'payrex:webhook'];

        $rawType = $this->payload['type'] ?? null;
        $type = is_string($rawType) ? trim($rawType) : '';

        if ($type !== '') {
            $tags[] = "payrex:event:{$type}";
        }

        $rawId = $this->payload['id'] ?? null;
        $id = is_string($rawId) ? trim($rawId) : '';

        if ($id !== '') {
            $tags[] = "payrex:id:{$id}";
        }

        return $tags;
    }

    /**
     * Dispatch the webhook events and mark the event as handled once all listeners finish.
     */
    public function handle(CacheFactory $cache): void
    {
        if ($this->deduplicationKey === null) {
            PayrexEvent::dispatchWebhook($this->payload);
            WebhookProcessed::dispatch($this->payload);

            return;
        }

        $store = $cache->store($this->cacheStore);

        if ($this->isAlreadyHandled($store, $this->deduplicationKey)) {
            return;
        }

        $this->processUnderLock($store, $this->deduplicationKey);
    }

    /**
     * Acquire the execution lock, double-check the handled state, dispatch listeners, and release the lock.
     */
    protected function processUnderLock(CacheRepository $store, string $deduplicationKey): void
    {
        $lock = $this->executionLock($store, $this->executionLockKey($deduplicationKey), $this->executionLockTtl());

        if (! $lock->get()) {
            if ($this->job instanceof SyncJob) {
                throw new RuntimeException("Webhook event [{$deduplicationKey}] is already being processed by another worker.");
            }

            if ($this->job !== null) {
                $this->release(20);
            }

            return;
        }

        $marker = WebhookController::processingMarker($this->processingToken);

        try {
            if ($this->isAlreadyHandled($store, $deduplicationKey)) {
                return;
            }

            $store->put($deduplicationKey, $marker, $this->processingTtl);

            try {
                PayrexEvent::dispatchWebhook($this->payload);
            } catch (Throwable $exception) {
                $this->extendProcessingTtl($store, $deduplicationKey, $marker);

                throw $exception;
            }

            $store->put($deduplicationKey, WebhookController::HANDLED, $this->deduplicationTtl);
        } finally {
            try {
                $lock->release();
            } catch (Throwable) {
                // Never mask an exception from webhook listeners during lock cleanup.
            }
        }

        WebhookProcessed::dispatch($this->payload);
    }

    /**
     * Release the processing marker and notify listeners when the job permanently fails.
     *
     * Uses the per-dispatch owner token to avoid wiping an already-handled marker or
     * another dispatch's active processing marker, while still recovering cleanly from
     * SIGALRM worker timeouts where this worker itself still holds the execution lock.
     */
    public function failed(Throwable $exception): void
    {
        if ($this->deduplicationKey !== null && ! $this->releaseProcessingMarker($this->deduplicationKey, $exception)) {
            return;
        }

        rescue(fn (): mixed => WebhookFailed::dispatch(
            $this->payload,
            $exception,
            attempt: max(1, $this->attempts()),
        ));
    }

    /**
     * Release the deduplication processing marker unless the event is already handled or owned by another dispatch.
     */
    protected function releaseProcessingMarker(string $deduplicationKey, Throwable $exception): bool
    {
        $store = app(CacheFactory::class)->store($this->cacheStore);
        $current = $store->get($deduplicationKey);

        if ($current === WebhookController::HANDLED || $this->isOwnedByAnotherDispatch($current)) {
            return false;
        }

        $store->forget($deduplicationKey);

        if ($exception instanceof TimeoutExceededException) {
            try {
                $this->executionLock($store, $this->executionLockKey($deduplicationKey), 1)->forceRelease();
            } catch (Throwable) {
                // Ignore lock cleanup errors after a worker timeout.
            }
        }

        return true;
    }

    /**
     * Determine whether a stored deduplication marker belongs to a different dispatch token.
     */
    protected function isOwnedByAnotherDispatch(mixed $current): bool
    {
        if (! is_string($current)) {
            return false;
        }

        $tokenPrefix = WebhookController::PROCESSING.':';

        if (! str_starts_with($current, $tokenPrefix)) {
            return false;
        }

        return $this->processingToken === null
            || $current !== WebhookController::processingMarker($this->processingToken);
    }

    /**
     * Extend the processing marker TTL across the next retry backoff window without masking listener exceptions.
     */
    protected function extendProcessingTtl(CacheRepository $store, string $deduplicationKey, string $marker): void
    {
        if ($this->job === null) {
            return;
        }

        try {
            $nextDelay = $this->nextBackoffDelaySeconds();

            $store->put(
                $deduplicationKey,
                $marker,
                max($this->processingTtl, $nextDelay + $this->processingTtl),
            );
        } catch (Throwable) {
            // Never mask the original listener exception if the cache store hiccups.
        }
    }

    /**
     * Compute the next retry backoff delay in seconds safely across int and DateTimeInterface entries.
     */
    protected function nextBackoffDelaySeconds(): int
    {
        $backoff = method_exists($this, 'backoff') ? $this->backoff() : $this->backoff;
        $entries = is_array($backoff) ? array_values($backoff) : [$backoff];

        if ($entries === []) {
            return 0;
        }

        $attempt = max(1, $this->attempts());
        $entry = $entries[$attempt - 1] ?? $entries[array_key_last($entries)];

        if (is_int($entry)) {
            return max(0, $entry);
        }

        if ($entry instanceof DateTimeInterface) {
            return max(0, $entry->getTimestamp() - CarbonImmutable::now()->getTimestamp());
        }

        return 0;
    }

    /**
     * Determine whether the deduplication cache already marks this event as handled.
     */
    protected function isAlreadyHandled(CacheRepository $store, string $deduplicationKey): bool
    {
        return $store->get($deduplicationKey) === WebhookController::HANDLED;
    }

    /**
     * Get the cache key used to serialize concurrent worker executions for the same webhook event.
     */
    protected function executionLockKey(string $deduplicationKey): string
    {
        return "{$deduplicationKey}:lock";
    }

    /**
     * Compute an execution lock TTL aligned with $timeout so dead locks expire well before retries are exhausted.
     */
    protected function executionLockTtl(): int
    {
        return min(max(1, $this->processingTtl), max(30, $this->timeout) + 15);
    }

    /**
     * Build a Cache Lock backed by the store's LockProvider or Laravel's CacheLock with ownership tracking.
     */
    protected function executionLock(CacheRepository $store, string $lockKey, int $ttl): Lock
    {
        $underlying = $store->getStore();

        if ($underlying instanceof LockProvider) {
            return $underlying->lock($lockKey, $ttl);
        }

        return new CacheLock($underlying, $lockKey, $ttl);
    }
}
