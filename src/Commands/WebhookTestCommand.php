<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands;

use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Prompts\Exceptions\NonInteractiveValidationException;
use LegionHQ\LaravelPayrex\Commands\Concerns\ChecksInteractivity;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Events\PayrexEvent;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;

use function Laravel\Prompts\search;
use function Laravel\Prompts\task;

final class WebhookTestCommand extends Command
{
    use ChecksInteractivity;
    use ConfirmableTrait;

    protected $signature = 'payrex:webhook-test
        {type? : The event type to simulate (e.g. payment_intent.succeeded)}
        {--data=* : A field of the event resource as key=value, such as metadata.order_id=1042}
        {--force : Dispatch the event without asking when the application is in production}';

    protected $description = 'Dispatch a synthetic webhook event locally for testing listeners';

    public function handle(): int
    {
        if (! $this->confirmToProceed('Application In Production: your listeners will handle a made-up event')) {
            return self::FAILURE;
        }

        try {
            $fields = $this->dataOption();

            $valid = array_column(WebhookEventType::cases(), 'value');
            $type = $this->argument('type');

            if ($type === null) {
                if (! $this->isPromptsInteractive()) {
                    $this->components->error('Pass a webhook event type argument when running non-interactively (for example payment_intent.succeeded).');

                    return self::FAILURE;
                }

                $type = search(
                    label: 'Search for an event type to simulate',
                    placeholder: 'E.g. payment_intent.succeeded',
                    options: function (?string $value) use ($valid): array {
                        $query = (string) $value;

                        if ($query === '') {
                            return $valid;
                        }

                        return array_values(
                            array_filter($valid, fn (string $eventType): bool => Str::contains($eventType, $query, ignoreCase: true))
                        );
                    },
                );
            }
        } catch (InvalidArgumentException|NonInteractiveValidationException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if (! in_array($type, $valid, true)) {
            $this->components->error("Invalid event type: {$type}");
            $this->components->bulletList($valid);

            return self::FAILURE;
        }

        task(
            label: "Dispatching {$type}...",
            callback: function () use ($type, $fields): void {
                PayrexEvent::dispatchWebhook($this->payload($type, $fields));
            },
        );

        $this->components->info("Dispatched {$type} event successfully.");

        return self::SUCCESS;
    }

    /**
     * Get the fields given with --data, keyed by their dot paths.
     *
     * @return array<string, bool|int|string|null>
     *
     * @throws InvalidArgumentException
     */
    protected function dataOption(): array
    {
        $fields = [];

        foreach ($this->option('data') as $field) {
            if (preg_match('/\A([^\s=.]+(?:\.[^\s=.]+)*)=(.*)\z/s', (string) $field, $matches) !== 1) {
                throw new InvalidArgumentException("Invalid --data value: {$field}. Give each field as key=value, such as metadata.order_id=1042.");
            }

            [, $path, $value] = $matches;

            $fields[$path] = $this->dataValue($path, $value);
        }

        return $fields;
    }

    /**
     * Read a --data value as the type PayRex sends: a whole number, true, false or null, otherwise text.
     *
     * Metadata stays text, because PayRex stores metadata values as strings.
     */
    protected function dataValue(string $path, string $value): bool|int|string|null
    {
        if (Str::startsWith($path, 'metadata.') || str_contains($path, '.metadata.')) {
            return $value;
        }

        $integer = filter_var($value, FILTER_VALIDATE_INT);

        return match (true) {
            $integer !== false => $integer,
            $value === 'true' => true,
            $value === 'false' => false,
            $value === 'null' => null,
            default => $value,
        };
    }

    /**
     * Build the event payload, with the --data fields set on its resource.
     *
     * Top-level fields go through WebhookPayload::make(), so a field the event
     * derives from, such as amount for amount_received, is followed. A dot path
     * sets only its own field and keeps the rest of the nested object or list.
     *
     * @param  array<string, bool|int|string|null>  $fields
     * @return array<array-key, mixed>
     */
    protected function payload(string $type, array $fields): array
    {
        [$nestedFields, $topLevelFields] = Arr::partition($fields, fn (mixed $value, string $path): bool => str_contains($path, '.'));

        $payload = WebhookPayload::make($type, $topLevelFields);

        foreach ($nestedFields as $path => $value) {
            Arr::set($payload, "data.{$path}", $value);
        }

        return $payload;
    }
}
