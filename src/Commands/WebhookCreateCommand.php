<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\form;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookCreateCommand extends Command
{
    protected $signature = 'payrex:webhook-create
        {--url= : The URL PayRex sends events to; with this option the command asks no questions}
        {--events=* : An event type to send, such as payment_intent.succeeded (repeat the option or separate with commas)}
        {--description= : A description for the endpoint}';

    protected $description = 'Create a new PayRex webhook endpoint';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client): int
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
                : $this->promptForEndpoint();

            /** @var WebhookEndpoint $webhook */
            $webhook = task(
                label: 'Creating webhook endpoint...',
                callback: fn () => $client->webhooks()->create(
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

            return self::SUCCESS;
        } catch (PayrexException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Ask for the endpoint's URL, events and description.
     *
     * @return array{url: string, events: list<string>, description: string}
     */
    protected function promptForEndpoint(): array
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
            ->add(function () {
                return multiselect(
                    label: 'Which events should this webhook listen to?',
                    options: $this->webhookEventOptions(),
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
     * Get the event types given with --events, accepting repeated options and comma-separated lists.
     *
     * @return list<string>
     */
    protected function eventsOption(): array
    {
        $events = [];

        foreach ((array) $this->option('events') as $option) {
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
     * Get the description given with --description, or null when the option was not passed.
     */
    protected function descriptionOption(): ?string
    {
        $description = $this->option('description');

        return is_string($description) ? $description : null;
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
            $options[$case->value] = $group.' — '.Str::after($case->value, '.');
        }

        return $options;
    }

    /**
     * Build table rows for displaying a webhook endpoint's details.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function webhookEndpointRows(WebhookEndpoint $webhook, bool $showSecretKey = false): array
    {
        $status = $webhook->status instanceof WebhookEndpointStatus
            ? $webhook->status->value
            : '-';

        $rows = [
            ['ID', $webhook->id ?? ''],
            ['URL', $webhook->url ?? '-'],
            ['Status', $status],
            ['Events', implode(PHP_EOL, $webhook->events)],
            ['Description', $webhook->description ?? '-'],
        ];

        if ($showSecretKey && $webhook->secretKey !== null) {
            $rows[] = ['Secret Key', $webhook->secretKey];
        }

        $rows[] = ['Created At', $webhook->createdAt ? date('Y-m-d H:i:s', $webhook->createdAt->getTimestamp()) : '-'];

        return $rows;
    }
}
