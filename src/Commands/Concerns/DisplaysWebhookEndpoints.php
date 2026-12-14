<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Commands\Concerns;

use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;

/**
 * Show webhook endpoints the same way in every payrex:webhook-* command.
 *
 * @internal
 */
trait DisplaysWebhookEndpoints
{
    /**
     * Build table rows for displaying a webhook endpoint's details.
     *
     * @return list<array{0: string, 1: string}>
     */
    protected function webhookEndpointRows(WebhookEndpoint $webhook, bool $showSecretKey = false): array
    {
        $rows = [
            ['ID', $webhook->id],
            ['URL', $webhook->url ?? '-'],
            ['Status', $this->webhookEndpointStatus($webhook)],
            ['Events', $webhook->events === [] ? '-' : implode(PHP_EOL, $webhook->events)],
            ['Description', $webhook->description === null || $webhook->description === '' ? '-' : $webhook->description],
        ];

        if ($showSecretKey && $webhook->secretKey() !== null && $webhook->secretKey() !== '') {
            $rows[] = ['Secret Key', $webhook->secretKey()];
        }

        $rows[] = ['Created At', $this->webhookEndpointCreatedAt($webhook)];

        return $rows;
    }

    /**
     * Get the endpoint's status for display, or "-" when PayRex sent none or one this package does not know.
     */
    protected function webhookEndpointStatus(WebhookEndpoint $webhook): string
    {
        return $webhook->status->value ?? '-';
    }

    /**
     * Get when the endpoint was created, in the application's timezone, or "-" when PayRex did not say.
     */
    protected function webhookEndpointCreatedAt(WebhookEndpoint $webhook): string
    {
        if ($webhook->createdAt === null) {
            return '-';
        }

        return $webhook->createdAt->setTimezone(date_default_timezone_get())->format('Y-m-d H:i:s');
    }
}
