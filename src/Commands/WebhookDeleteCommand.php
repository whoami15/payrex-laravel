<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Laravel\Prompts\Exceptions\NonInteractiveValidationException;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChecksInteractivity;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChoosesWebhookEndpoint;
use LegionHQ\LaravelPayrex\Commands\Concerns\DisplaysWebhookEndpoints;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\PayrexClient;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\table;
use function Laravel\Prompts\task;

final class WebhookDeleteCommand extends Command
{
    use ChecksInteractivity;
    use ChoosesWebhookEndpoint;
    use DisplaysWebhookEndpoints;

    protected $signature = 'payrex:webhook-delete
        {id? : The webhook endpoint ID (when left out, you pick one from a list)}
        {--force : Delete without asking for confirmation}';

    protected $description = 'Delete a PayRex webhook endpoint';

    /**
     * Execute the console command.
     */
    public function handle(PayrexClient $client): int
    {
        try {
            if ($this->option('force') !== true && ! $this->isPromptsInteractive()) {
                $this->components->warn('Deletion cancelled. To delete without being asked, pass --force.');

                return self::FAILURE;
            }

            $id = $this->resolveWebhookEndpointId('Which webhook endpoint do you want to delete?');

            if ($id === null) {
                return self::FAILURE;
            }

            $webhook = task(
                label: 'Fetching webhook endpoint...',
                callback: fn (): WebhookEndpoint => $client->webhooks()->retrieve($id),
            );

            table(
                headers: ['Field', 'Value'],
                rows: $this->webhookEndpointRows($webhook),
            );

            if (! $this->confirmedDeletion()) {
                $this->components->warn('Deletion cancelled. To delete without being asked, pass --force.');

                return self::FAILURE;
            }

            task(
                label: 'Deleting webhook endpoint...',
                callback: fn (): DeletedResource => $client->webhooks()->delete($id),
            );

            $this->components->info('Webhook endpoint deleted successfully.');

            return self::SUCCESS;
        } catch (PayrexException|MissingSecretKeyException|InvalidArgumentException|NonInteractiveValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Determine if the deletion may go ahead: --force, or a yes to the question.
     *
     * Without a terminal the question cannot be asked and the answer is no, so a
     * script has to pass --force; the declined deletion is a failure, like
     * Laravel's own confirmations, so the script does not report success.
     */
    protected function confirmedDeletion(): bool
    {
        if ($this->option('force') === true) {
            return true;
        }

        return confirm(label: 'Are you sure you want to delete this webhook endpoint?', default: false);
    }
}
