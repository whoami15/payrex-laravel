<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Laravel\Prompts\Exceptions\NonInteractiveValidationException;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChecksInteractivity;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChoosesWebhookEndpoint;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Commands\Concerns\ReadsWebhookEvents;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookUpdateCommand extends Command
{
    use ChecksInteractivity;
    use ChoosesWebhookEndpoint;
    use DisplaysWebhookEndpoints;
    use ReadsWebhookEvents;

    protected $signature = 'payrex:webhook-update
        {id? : The webhook endpoint ID (when left out, you pick one from a list)}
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
            $hasOptions = $this->validateOptions();

            if (! $hasOptions && ! $this->isPromptsInteractive()) {
                $this->components->error('Pass at least one of --url, --events, or --description when running non-interactively.');

                return self::FAILURE;
            }

            $id = $this->resolveWebhookEndpointId('Which webhook endpoint do you want to update?');

            if ($id === null) {
                return self::FAILURE;
            }

            $webhook = task(
                label: 'Fetching webhook endpoint...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->retrieve($id),
            );

            $this->components->info("Updating webhook endpoint: {$webhook->id}");

            $responses = $hasOptions
                ? $this->endpointFromOptions($webhook)
                : $this->promptForEndpoint($webhook);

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
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException|NonInteractiveValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Validate any passed CLI options before hitting the PayRex API, returning true when at least one option was passed.
     */
    protected function validateOptions(): bool
    {
        $url = $this->option('url');
        $description = $this->option('description');
        $eventsPassed = $this->option('events') !== [];

        if ($eventsPassed && $this->eventsOption() === []) {
            throw new InvalidArgumentException('The --events option must include at least one event type.');
        }

        if (is_string($url)) {
            $trimmedUrl = trim($url);

            if ($trimmedUrl === '') {
                throw new InvalidArgumentException('The --url option cannot be empty.');
            }

            if (! $this->isValidHttpsUrl($trimmedUrl)) {
                throw new InvalidArgumentException('The --url option must be a valid HTTPS URL (PayRex requires https:// for webhook endpoints).');
            }
        }

        return is_string($url) || is_string($description) || $eventsPassed;
    }

    /**
     * Build the new values from the validated options, keeping the endpoint's current value for each option left out.
     *
     * @return array{url: string|null, events: list<string>, description: string|null}
     */
    protected function endpointFromOptions(WebhookEndpoint $webhook): array
    {
        $url = $this->option('url');
        $description = $this->option('description');
        $eventsPassed = $this->option('events') !== [];

        return [
            'url' => is_string($url) ? trim($url) : $webhook->url,
            'events' => $eventsPassed ? $this->eventsOption() : $webhook->events,
            'description' => is_string($description) ? $description : $webhook->description,
        ];
    }

    /**
     * Ask for the endpoint's new URL, events and description, starting from the current ones.
     *
     * @return array{url: string, events: list<string>, description: string|null}
     */
    protected function promptForEndpoint(WebhookEndpoint $webhook): array
    {
        $responses = $this->promptForWebhookEndpoint(
            defaultEvents: $webhook->events,
            defaultUrl: $webhook->url ?? '',
            defaultDescription: $webhook->description ?? '',
        );

        return [
            'url' => $responses['url'],
            'events' => $responses['events'],
            'description' => $responses['description'] === '' && $webhook->description === null ? null : $responses['description'],
        ];
    }
}
