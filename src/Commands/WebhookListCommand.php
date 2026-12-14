<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookListCommand extends Command
{
    use DisplaysWebhookEndpoints;

    protected $signature = 'payrex:webhook-list';

    protected $description = 'List all PayRex webhook endpoints';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client): int
    {
        try {
            $rows = task(
                label: 'Fetching webhook endpoints...',
                callback: fn (): array => $client->webhooks()->lazy()
                    ->map($this->webhookEndpointRow(...))
                    ->all(),
            );

            if ($rows === []) {
                $this->components->warn('No webhook endpoints found.');

                return self::SUCCESS;
            }

            table(
                headers: ['ID', 'URL', 'Status', 'Events', 'Created At'],
                rows: $rows,
            );

            return self::SUCCESS;
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Build the table row for a webhook endpoint.
     *
     * @return array<int, string>
     */
    protected function webhookEndpointRow(WebhookEndpoint $webhook): array
    {
        $eventCount = count($webhook->events);
        $events = Str::plural('event', $eventCount);

        return [
            $webhook->id,
            $webhook->url ?? '-',
            $this->webhookEndpointStatus($webhook),
            "{$eventCount} {$events}",
            $this->webhookEndpointCreatedAt($webhook),
        ];
    }
}
