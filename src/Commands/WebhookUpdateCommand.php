<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChoosesWebhookEndpoint;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Commands\Concerns\ReadsWebhookEvents;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\form;
use function Laravel\Prompts\multiselect;
use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookUpdateCommand extends Command implements PromptsForMissingInput
{
    use ChoosesWebhookEndpoint;
    use DisplaysWebhookEndpoints;
    use ReadsWebhookEvents;

    protected $signature = 'payrex:webhook-update
        {id : The webhook endpoint ID (when left out, you pick one from a list)}
        {--url= : The new URL; passing any option makes the command ask no questions and keep what you leave out}
        {--events=* : An event type to send; replaces the current list (repeat the option or separate with commas)}
        {--description= : The new description}';

    protected $description = 'Update an existing PayRex webhook endpoint';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client): int
    {
        try {
            $id = $this->argument('id');

            $webhook = task(
                label: 'Fetching webhook endpoint...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->retrieve($id),
            );

            $this->components->info("Updating webhook endpoint: {$webhook->id}");

            $responses = $this->endpointFromOptions($webhook) ?? $this->promptForEndpoint($webhook);

            $updated = task(
                label: 'Saving changes...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->update(
                    $id,
                    url: $responses['url'],
                    events: $responses['events'],
                    description: $responses['description'],
                ),
            );

            $this->components->info('Webhook endpoint updated successfully.');

            table(
                headers: ['Field', 'Value'],
                rows: $this->webhookEndpointRows($updated),
            );

            return self::SUCCESS;
        } catch (PayrexException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Ask for the arguments that were not given: the endpoint, chosen from a search of the account's endpoints.
     *
     * @return array<string, Closure(): string>
     */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'id' => fn (): string => $this->chooseWebhookEndpoint('Which webhook endpoint do you want to update?'),
        ];
    }

    /**
     * Build the new values from the options, keeping the endpoint's current value for each option left out.
     *
     * @return array{url: string, events: list<string>, description: string}|null Null when no option was passed.
     */
    protected function endpointFromOptions(WebhookEndpoint $webhook): ?array
    {
        $url = $this->option('url');
        $description = $this->option('description');
        $events = $this->eventsOption();

        if (! is_string($url)) {
            if (! is_string($description)) {
                if ($events === []) {
                    return null;
                }
            }
        }

        return [
            'url' => is_string($url) ? $url : ($webhook->url ?? ''),
            'events' => $events === [] ? $webhook->events : $events,
            'description' => is_string($description) ? $description : ($webhook->description ?? ''),
        ];
    }

    /**
     * Ask for the endpoint's new URL, events and description, starting from the current ones.
     *
     * @return array{url: string, events: list<string>, description: string}
     */
    protected function promptForEndpoint(WebhookEndpoint $webhook): array
    {
        /** @var array{url: string, events: list<string>, description: string} $responses */
        $responses = form()
            ->text(
                label: 'Webhook URL',
                default: $webhook->url ?? '',
                required: 'The webhook URL is required.',
                validate: ['url'],
                name: 'url',
            )
            ->add(function () use ($webhook): array {
                return multiselect(
                    label: 'Which events should this webhook listen to?',
                    options: $this->webhookEventOptions(),
                    default: $webhook->events,
                    scroll: 12,
                    required: 'You must select at least one event.',

                );
            }, name: 'events')
            ->text(
                label: 'Description',
                default: $webhook->description ?? '',
                name: 'description',
            )
            ->submit();

        return $responses;
    }
}
