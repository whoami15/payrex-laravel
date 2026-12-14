<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands\Concerns;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Events\Dispatcher as EventDispatcher;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;

/**
 * Read the event types of an endpoint from --events or a multiselect, for the commands that create and update one.
 *
 * @internal
 */
trait ReadsWebhookEvents
{
    /**
     * Get the event types given with --events, accepting repeated options and comma-separated lists.
     *
     * @return list<string>
     */
    protected function eventsOption(): array
    {
        $events = [];

        foreach ($this->option('events') as $option) {
            if (! is_string($option)) {
                continue;
            }

            foreach (explode(',', $option) as $event) {
                if (trim($event) !== '') {
                    $events[] = trim($event);
                }
            }
        }

        return $events;
    }

    /**
     * Get the event types whose event class the application has a listener for, to preselect when creating an endpoint.
     *
     * Only listeners registered for the class itself count: a wildcard
     * listener such as Telescope's, or one for WebhookReceived, receives
     * every event and says nothing about which ones the application handles.
     * Under Event::fake() the dispatcher is a fake whose listeners cannot
     * be read, so nothing is preselected.
     *
     * @return list<string>
     */
    protected function listenedWebhookEvents(Dispatcher $dispatcher): array
    {
        if (! $dispatcher instanceof EventDispatcher) {
            return [];
        }

        $listeners = $dispatcher->getRawListeners();
        $events = [];

        foreach (WebhookEventType::cases() as $case) {
            if (($listeners[$case->eventClass()] ?? []) !== []) {
                $events[] = $case->value;
            }
        }

        return $events;
    }

    /**
     * Get the available webhook event types as multiselect options.
     *
     * @return array<string, string>
     */
    protected function webhookEventOptions(): array
    {
        $options = [];

        foreach (WebhookEventType::cases() as $case) {
            $group = Str::headline(Str::before($case->value, '.'));
            $event = Str::after($case->value, '.');
            $options[$case->value] = "{$group} — {$event}";
        }

        return $options;
    }
}
