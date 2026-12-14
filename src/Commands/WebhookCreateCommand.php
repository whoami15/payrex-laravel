<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Events\Dispatcher as EventDispatcher;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Prompts\Exceptions\NonInteractiveValidationException;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChecksInteractivity;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\form;
use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookCreateCommand extends Command
{
    use ChecksInteractivity;
    use DisplaysWebhookEndpoints;

    protected $signature = 'payrex:webhook-create
        {--url= : The URL PayRex sends events to; with this option the command asks no questions}
        {--events=* : An event type to send, such as payment_intent.succeeded (repeat the option or separate with commas)}
        {--description= : A description for the endpoint}';

    protected $description = 'Create a new PayRex webhook endpoint';

    public function handle(PayrexClient $client, Dispatcher $events): int
    {
        $optionsError = $this->optionsError();

        if ($optionsError !== null) {
            $this->components->error($optionsError);

            return self::FAILURE;
        }

        try {
            $url = $this->option('url');
            $endpoint = is_string($url)
                ? ['url' => trim($url), 'events' => $this->eventsOption(), 'description' => $this->descriptionOption()]
                : $this->askForEndpoint($events);

            $webhook = task(
                label: 'Creating webhook endpoint...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->create(
                    url: $endpoint['url'],
                    events: $endpoint['events'],
                    description: $endpoint['description'] === '' ? null : $endpoint['description'],
                ),
            );

            $this->components->info('Webhook endpoint created successfully.');

            table(
                headers: ['Field', 'Value'],
                rows: $this->webhookEndpointRows($webhook),
            );

            if ($webhook->secretKey() !== null && $webhook->secretKey() !== '') {
                $this->line('Add this line to your .env file, so the app can verify the webhooks PayRex sends:');
                $this->line("PAYREX_WEBHOOK_SECRET={$webhook->secretKey()}");
            }

            return self::SUCCESS;
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException|NonInteractiveValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Say what is wrong with the given options, before anything is asked or sent.
     */
    protected function optionsError(): ?string
    {
        $url = $this->option('url');
        $events = $this->eventsOption();

        if ($this->option('events') !== [] && $events === []) {
            return 'The --events option must include at least one event type.';
        }

        if (! is_string($url)) {
            return $this->isPromptsInteractive() ? null : 'Pass --url and at least one --events option when running non-interactively.';
        }

        if (trim($url) === '') {
            return 'The --url option cannot be empty.';
        }

        if (! $this->isHttpsUrl($url)) {
            return 'The --url option must be a valid HTTPS URL (PayRex requires https:// for webhook endpoints).';
        }

        return $events === [] ? 'Pass at least one --events option together with --url.' : null;
    }

    /**
     * Get the event types given with --events, which may be repeated or hold a comma-separated list.
     *
     * @return list<string>
     */
    protected function eventsOption(): array
    {
        $options = array_filter($this->option('events'), is_string(...));
        $events = array_map(trim(...), explode(',', implode(',', $options)));

        return array_values(array_unique(array_filter($events, fn (string $event): bool => $event !== '')));
    }

    protected function descriptionOption(): string
    {
        $description = $this->option('description');

        return is_string($description) ? $description : '';
    }

    /**
     * Ask for the URL, events and description in a form, where Ctrl+U goes back to the question before.
     *
     * @return array{url: string, events: list<string>, description: string}
     */
    protected function askForEndpoint(Dispatcher $dispatcher): array
    {
        $defaultEvents = $this->eventsOption() ?: $this->listenedWebhookEvents($dispatcher);

        /** @var array{url: string, events: list<string>, description: string} $answers */
        $answers = form()
            ->text(
                label: 'Webhook URL',
                placeholder: 'https://example.com/payrex/webhook',
                required: 'The webhook URL is required.',
                validate: fn (string $value): ?string => $this->isHttpsUrl($value)
                    ? null
                    : 'The webhook URL must be a valid HTTPS URL (PayRex requires https:// for webhook endpoints).',
                name: 'url',
            )
            ->multiselect(
                label: 'Which events should this webhook listen to?',
                options: $this->webhookEventOptions($defaultEvents),
                default: $defaultEvents,
                scroll: 12,
                required: 'You must select at least one event.',
                name: 'events',
            )
            ->text(
                label: 'Description',
                placeholder: 'Optional description for this webhook endpoint',
                default: $this->descriptionOption(),
                name: 'description',
            )
            ->submit();

        return [...$answers, 'url' => trim($answers['url'])];
    }

    /**
     * Get the event types whose event class the application has a listener for, to preselect them.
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
     * Get the events to choose from, including a preselected one that this package does not know.
     *
     * @param  list<string>  $defaultEvents
     * @return array<string, string>
     */
    protected function webhookEventOptions(array $defaultEvents): array
    {
        $options = [];

        foreach (WebhookEventType::cases() as $case) {
            $group = Str::headline(Str::before($case->value, '.'));
            $event = Str::after($case->value, '.');
            $options[$case->value] = "{$group} — {$event}";
        }

        return $options + array_combine($defaultEvents, $defaultEvents);
    }

    protected function isHttpsUrl(string $url): bool
    {
        return Str::isUrl(trim($url), ['https']);
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    protected function webhookEndpointRows(WebhookEndpoint $webhook): array
    {
        $rows = [
            ['ID', $webhook->id],
            ['URL', $webhook->url ?? '-'],
            ['Status', $this->webhookEndpointStatus($webhook)],
            ['Events', $webhook->events === [] ? '-' : implode(PHP_EOL, $webhook->events)],
            ['Description', $webhook->description === null || $webhook->description === '' ? '-' : $webhook->description],
        ];

        if ($webhook->secretKey() !== null && $webhook->secretKey() !== '') {
            $rows[] = ['Secret Key', $webhook->secretKey()];
        }

        $rows[] = ['Created At', $this->webhookEndpointCreatedAt($webhook)];

        return $rows;
    }
}
