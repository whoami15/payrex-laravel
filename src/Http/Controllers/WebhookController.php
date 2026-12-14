<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Http\Controllers;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use Throwable;

final class WebhookController
{
    protected const int DEDUPLICATION_TTL = 4 * 24 * 60 * 60;

    protected const int PROCESSING_TTL = 5 * 60;

    protected const string PROCESSING = 'processing';

    protected const string HANDLED = 'handled';

    /**
     * Create a new webhook controller instance.
     */
    public function __construct(
        protected readonly Repository $cache,
        protected readonly bool $deduplicate = true,
    ) {}

    /**
     * Handle an incoming PayRex webhook request.
     *
     * An event is marked as being processed while its listeners run and as
     * handled only once they finish. If the process dies in between, the
     * short-lived processing mark expires and PayRex's retry is handled.
     */
    public function __invoke(Request $request): Response
    {
        /** @var array<array-key, mixed> $payload */
        $payload = $request->json()->all();

        if ($payload === []) {
            return new Response('Empty webhook payload', 400);
        }

        $key = $this->deduplicationKey($payload);

        if ($key !== null) {
            if (! $this->cache->add($key, self::PROCESSING, self::PROCESSING_TTL)) {
                return $this->cache->get($key) === self::HANDLED
                    ? new Response('Webhook already handled', 200)
                    : new Response('Webhook is still being handled', 409);
            }
        }

        try {
            PayrexEvent::dispatchWebhook($payload);
        } catch (Throwable $exception) {
            if ($key !== null) {
                $this->cache->forget($key);
            }

            throw $exception;
        }

        if ($key !== null) {
            $this->cache->put($key, self::HANDLED, self::DEDUPLICATION_TTL);
        }

        return new Response('Webhook handled', 200);
    }

    /**
     * Get the cache key that tracks the event, or null when the event is not deduplicated.
     *
     * @param  array<array-key, mixed>  $payload
     */
    protected function deduplicationKey(array $payload): ?string
    {
        if (! $this->deduplicate) {
            return null;
        }

        $eventId = $payload['id'] ?? null;

        if (! is_string($eventId)) {
            return null;
        }

        if ($eventId === '') {
            return null;
        }

        return "payrex:webhook:{$eventId}";
    }
}
