<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Str;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

use function Laravel\Prompts\search;
use function Laravel\Prompts\task;

final class WebhookTestCommand extends Command
{
    use ConfirmableTrait;

    protected $signature = 'payrex:webhook-test
        {type? : The event type to simulate (e.g. payment_intent.succeeded)}
        {--force : Dispatch the event without asking when the application is in production}';

    protected $description = 'Dispatch a synthetic webhook event locally for testing listeners';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        if (! $this->confirmToProceed('Application In Production: your listeners will handle a made-up event')) {
            return self::FAILURE;
        }

        $valid = array_column(WebhookEventType::cases(), 'value');

        $type = $this->argument('type') !== null
            ? (string) $this->argument('type')
            : search(
                label: 'Search for an event type to simulate',
                placeholder: 'E.g. payment_intent.succeeded',
                options: function (string $value) use ($valid): array {
                    if ($value === '') {
                        return $valid;
                    }

                    return array_values(
                        array_filter($valid, fn (string $eventType): bool => Str::contains($eventType, $value, ignoreCase: true))
                    );
                },
            );

        if (! in_array($type, $valid, true)) {
            $this->components->error("Invalid event type: {$type}");
            $this->components->bulletList($valid);

            return self::FAILURE;
        }

        task(
            label: "Dispatching {$type}...",
            callback: function () use ($type): void {
                PayrexEvent::dispatchWebhook(WebhookPayload::make($type));
            },
        );

        $this->components->info("Dispatched {$type} event successfully.");

        return self::SUCCESS;
    }
}
