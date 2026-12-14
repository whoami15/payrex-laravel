<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands\Concerns;

use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\search;
use function Laravel\Prompts\task;
use function Laravel\Prompts\text;

/**
 * Ask which webhook endpoint a command should act on when its ID was not given.
 *
 * @internal
 */
trait ChoosesWebhookEndpoint
{
    /**
     * Resolve the webhook endpoint ID from the CLI argument or an interactive picker when omitted.
     */
    protected function resolveWebhookEndpointId(string $label): ?string
    {
        $id = $this->argument('id');

        if (is_string($id)) {
            return $id;
        }

        if (! $this->isPromptsInteractive()) {
            $this->components->error('Pass a webhook endpoint ID argument when running non-interactively.');

            return null;
        }

        return $this->chooseWebhookEndpoint($label);
    }

    /**
     * Search the account's webhook endpoints and return the ID of the one chosen.
     *
     * When the endpoints cannot be listed, or there are none, this says why
     * and asks for the ID instead, as the command did before it could list.
     * The search may be null: Laravel's plain prompt, used on Windows,
     * passes null when the search is answered with nothing.
     */
    protected function chooseWebhookEndpoint(string $label): string
    {
        try {
            $options = task(label: 'Fetching webhook endpoints...', callback: $this->webhookEndpointOptions(...));
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException $exception) {
            $this->components->error("Could not list the webhook endpoints: {$exception->getMessage()}");

            return $this->askForWebhookEndpointId();
        }

        if ($options === []) {
            $this->components->warn('PayRex has no webhook endpoints for this API key.');

            return $this->askForWebhookEndpointId();
        }

        return (string) search(
            label: $label,
            options: fn (?string $value): array => (string) $value === ''
                ? $options
                : array_filter($options, fn (string $option): bool => Str::contains($option, (string) $value, ignoreCase: true)),
            placeholder: 'Search by ID, URL or status',
            scroll: 10,
            required: 'The webhook endpoint ID is required.',
        );
    }

    /**
     * Get every webhook endpoint as a search option, keyed by ID.
     *
     * @return array<string, string>
     *
     * @throws PayrexException
     */
    protected function webhookEndpointOptions(): array
    {
        return $this->laravel->make(PayrexClient::class)->webhooks()->lazy()
            ->mapWithKeys(fn (WebhookEndpoint $endpoint): array => [
                $endpoint->id => "{$endpoint->id} — ".($endpoint->url ?? '-')." ({$this->webhookEndpointStatus($endpoint)})",
            ])
            ->all();
    }

    /**
     * Ask for the ID of a webhook endpoint.
     */
    protected function askForWebhookEndpointId(): string
    {
        return text(label: 'What is the webhook endpoint ID?', required: 'The webhook endpoint ID is required.');
    }
}
