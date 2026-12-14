<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Closure;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChoosesWebhookEndpoint;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEndpointStatus;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookToggleCommand extends Command implements PromptsForMissingInput
{
    use ChoosesWebhookEndpoint;
    use DisplaysWebhookEndpoints;

    protected $signature = 'payrex:webhook-toggle {id : The webhook endpoint ID (when left out, you pick one from a list)}';

    protected $description = 'Toggle a PayRex webhook endpoint between enabled and disabled';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client): int
    {
        try {
            $id = $this->argument('id');

            $toggled = task(
                label: 'Toggling webhook endpoint...',
                callback: function () use ($client, $id): WebhookEndpoint {
                    $webhook = $client->webhooks()->retrieve($id);

                    return $webhook->status === WebhookEndpointStatus::Enabled
                        ? $client->webhooks()->disable($id)
                        : $client->webhooks()->enable($id);
                },
            );

            $status = $toggled->status instanceof WebhookEndpointStatus
                ? $toggled->status->value
                : 'updated';

            $this->components->info("Webhook endpoint {$status} successfully.");

            table(
                headers: ['Field', 'Value'],
                rows: $this->webhookEndpointRows($toggled),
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
            'id' => fn (): string => $this->chooseWebhookEndpoint('Which webhook endpoint do you want to enable or disable?'),
        ];
    }
}
