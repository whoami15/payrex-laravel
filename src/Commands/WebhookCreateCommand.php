<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Commands\Concerns\ReadsWebhookEvents;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\form;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookCreateCommand extends Command
{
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

        if (is_string($url)) {
            if ($this->eventsOption() === []) {
                $this->components->error('Pass at least one --events option together with --url.');

                return self::FAILURE;
            }
        }

        try {
            $responses = is_string($url)
                ? ['url' => $url, 'events' => $this->eventsOption(), 'description' => $this->descriptionOption() ?? '']
                : $this->promptForEndpoint($events);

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

            if ($webhook->secretKey !== null) {
                $this->line('Add this line to your .env file, so the app can verify the webhooks PayRex sends:');
                $this->line("PAYREX_WEBHOOK_SECRET={$webhook->secretKey}");
            }

            return self::SUCCESS;
        } catch (PayrexException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Ask for the endpoint's URL, events and description, with the events the application listens to already selected.
     *
     * @return array{url: string, events: list<string>, description: string}
     */
    protected function promptForEndpoint(Dispatcher $events): array
    {
        /** @var array{url: string, events: list<string>, description: string} $responses */
        $responses = form()
            ->text(
                label: 'Webhook URL',
                placeholder: 'https://example.com/payrex/webhook',
                required: 'The webhook URL is required.',
                validate: ['url'],
                name: 'url',
            )
            ->add(function () use ($events): array {
                return multiselect(
                    label: 'Which events should this webhook listen to?',
                    options: $this->webhookEventOptions(),
                    default: $this->listenedWebhookEvents($events),
                    scroll: 12,
                    required: 'You must select at least one event.',

                );
            }, name: 'events')
            ->text(
                label: 'Description',
                placeholder: 'Optional description for this webhook endpoint',
                name: 'description',
            )
            ->submit();

        return $responses;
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
