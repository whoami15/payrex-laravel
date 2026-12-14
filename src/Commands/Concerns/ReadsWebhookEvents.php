<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands\Concerns;

use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;

use function Laravel\Prompts\form;

/**
 * Shared option parsing, HTTPS validation, and interactive endpoint form for webhook create and update commands.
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

        return array_values(array_unique($events));
    }

    /**
     * Get the available webhook event types as multiselect options, merging any unrecognized event names.
     *
     * @param  list<string>  $extraEvents
     * @return array<string, string>
     */
    protected function webhookEventOptions(array $extraEvents = []): array
    {
        $options = [];

        foreach (WebhookEventType::cases() as $case) {
            $group = Str::headline(Str::before($case->value, '.'));
            $event = Str::after($case->value, '.');
            $options[$case->value] = "{$group} — {$event}";
        }

        foreach ($extraEvents as $event) {
            if (! array_key_exists($event, $options)) {
                $options[$event] = $event;
            }
        }

        return $options;
    }

    /**
     * Determine whether the given URL is a valid HTTPS URL with a host.
     */
    protected function isValidHttpsUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }

        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($scheme) && strtolower($scheme) === 'https' && is_string($host) && $host !== '';
    }

    /**
     * Prompt interactively for a webhook endpoint's URL, events, and description with Ctrl+U form revert support.
     *
     * @param  list<string>  $defaultEvents
     * @return array{url: string, events: list<string>, description: string}
     */
    protected function promptForWebhookEndpoint(
        array $defaultEvents = [],
        string $defaultUrl = '',
        string $defaultDescription = '',
        string $urlPlaceholder = '',
        string $descriptionPlaceholder = '',
    ): array {
        $options = $this->webhookEventOptions($defaultEvents);

        /** @var array{url: string, events: list<string>, description: string} $responses */
        $responses = form()
            ->text(
                label: 'Webhook URL',
                placeholder: $urlPlaceholder,
                default: $defaultUrl,
                required: 'The webhook URL is required.',
                validate: fn (string $value): ?string => $this->isValidHttpsUrl(trim($value))
                    ? null
                    : 'The webhook URL must be a valid HTTPS URL (PayRex requires https:// for webhook endpoints).',
                name: 'url',
            )
            ->multiselect(
                label: 'Which events should this webhook listen to?',
                options: $options,
                default: $defaultEvents,
                scroll: 12,
                required: 'You must select at least one event.',
                name: 'events',
            )
            ->text(
                label: 'Description',
                placeholder: $descriptionPlaceholder,
                default: $defaultDescription,
                name: 'description',
            )
            ->submit();

        return [
            'url' => trim($responses['url']),
            'events' => $responses['events'],
            'description' => $responses['description'],
        ];
    }
}
