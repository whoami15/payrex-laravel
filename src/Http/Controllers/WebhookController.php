<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Http\Controllers;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Events\WebhookFailed;
use LegionHQ\LaravelPayrex\Events\WebhookProcessed;
use Throwable;

final class WebhookController
{
    protected const string PROCESSING = 'processing';

    protected const string HANDLED = 'handled';

    /**
     * How long an event stays refused when the PHP process dies while its listeners run.
     */
    protected const int PROCESSING_SECONDS = 5 * 60;

    /**
     * PayRex sends an event again for up to 3 days.
     */
    protected const int HANDLED_SECONDS = 4 * 24 * 60 * 60;

    public function __construct(
        protected readonly Repository $cache,
    ) {}

    /**
     * Dispatch the Laravel events of a webhook. An event that PayRex delivers again is handled only once.
     */
    public function __invoke(Request $request): Response
    {
        $payload = json_decode($request->getContent(), true);

        if (! PayrexEvent::isValidWebhookPayload($payload)) {
            return new Response('Malformed webhook payload', 400);
        }

        $eventId = $payload['id'] ?? null;
        $key = 'payrex:webhook:'.(is_string($eventId) && filled($eventId) ? $eventId : Str::uuid());

        if (! $this->cache->add($key, self::PROCESSING, self::PROCESSING_SECONDS)) {
            $mark = $this->cache->get($key);

            if ($mark === self::HANDLED) {
                return new Response('Webhook already handled', 200);
            }

            // Laravel's null store adds nothing and has no mark either: handle every delivery then
            if ($mark !== null) {
                return new Response('Webhook is still being handled', 409);
            }
        }

        try {
            PayrexEvent::dispatchWebhook($payload);
        } catch (Throwable $exception) {
            rescue(fn (): bool => $this->cache->forget($key));
            rescue(fn (): mixed => WebhookFailed::dispatch($payload, $exception));

            throw $exception;
        }

        // The listeners have finished, so an exception from here on must not make PayRex send the event again
        rescue(fn (): bool => $this->cache->put($key, self::HANDLED, self::HANDLED_SECONDS));
        rescue(fn (): mixed => WebhookProcessed::dispatch($payload));

        return new Response('Webhook handled', 200);
    }
}
