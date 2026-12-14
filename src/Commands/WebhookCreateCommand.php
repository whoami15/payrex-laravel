<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Events\Dispatcher as EventDispatcher;
use InvalidArgumentException;
use Laravel\Prompts\Exceptions\NonInteractiveValidationException;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChecksInteractivity;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Commands\Concerns\ReadsWebhookEvents;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookCreateCommand extends Command
{
    use ChecksInteractivity;
    use DisplaysWebhookEndpoints;
    use ReadsWebhookEvents;

    protected $signature = 'payrex:webhook-create
        {--url= : The URL PayRex sends events to; with this option the command asks no questions}
        {--events=* : An event type to send, such as payment_intent.succeeded (repeat the option or separate with commas)}
        {--description= : A description for the endpoint}';

    protected $description = 'Create a new PayRex webhook endpoint';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client, Dispatcher $events): int
    {
        $url = $this->option('url');
        $eventsPassed = $this->option('events') !== [];
        $parsedEvents = $this->eventsOption();

        if ($eventsPassed && $parsedEvents === []) {
            $this->components->error('The --events option must include at least one event type.');

            return self::FAILURE;
        }

        if (is_string($url)) {
            $trimmedUrl = trim($url);

            if ($trimmedUrl === '') {
                $this->components->error('The --url option cannot be empty.');

                return self::FAILURE;
            }

            if (! $this->isValidHttpsUrl($trimmedUrl)) {
                $this->components->error('The --url option must be a valid HTTPS URL (PayRex requires https:// for webhook endpoints).');

                return self::FAILURE;
            }

            if ($parsedEvents === []) {
                $this->components->error('Pass at least one --events option together with --url.');

                return self::FAILURE;
            }

            $url = $trimmedUrl;
        } elseif (! $this->isPromptsInteractive()) {
            $this->components->error('Pass --url and at least one --events option when running non-interactively.');

            return self::FAILURE;
        }

        try {
            $responses = is_string($url)
                ? ['url' => $url, 'events' => $parsedEvents, 'description' => $this->descriptionOption() ?? '']
                : $this->promptForWebhookEndpoint(
                    defaultEvents: $parsedEvents !== [] ? $parsedEvents : $this->listenedWebhookEvents($events),
                    defaultDescription: $this->descriptionOption() ?? '',
                    urlPlaceholder: 'https://example.com/payrex/webhook',
                    descriptionPlaceholder: 'Optional description for this webhook endpoint',
                );

            $webhook = task(
                label: 'Creating webhook endpoint...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->create(
                    url: $responses['url'],
                    events: $responses['events'],
                    description: $responses['description'] === '' ? null : $responses['description'],
                ),
            );

            $this->components->info('Webhook endpoint created successfully.');

            table(
                headers: ['Field', 'Value'],
                rows: $this->webhookEndpointRows($webhook, showSecretKey: true),
            );

            if ($webhook->secretKey !== null && $webhook->secretKey !== '') {
                $this->line('Add this line to your .env file, so the app can verify the webhooks PayRex sends:');
                $this->line("PAYREX_WEBHOOK_SECRET={$webhook->secretKey}");
            }

            return self::SUCCESS;
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException|NonInteractiveValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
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

        return array_values(array_unique($events));
    }

    /**
     * Get the description given with --description, or null when the option was not passed.
     */
    protected function descriptionOption(): ?string
    {
        $description = $this->option('description');

        return is_string($description) ? $description : null;
    }
}
