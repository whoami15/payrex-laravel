<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use Illuminate\Support\LazyCollection;
use LegionHQ\LaravelPayrex\Data\DeletedResource;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\WebhookEndpoint;
use LegionHQ\LaravelPayrex\Enums\WebhookEventType;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;

final class WebhookResource extends ApiResource
{
    /**
     * Get the base URI for this resource.
     */
    protected function resourceUri(): string
    {
        return '/webhooks';
    }

    /**
     * Create a webhook endpoint that PayRex sends the given events to.
     *
     * @param  array<int, WebhookEventType|string>  $events
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function create(
        string $url,
        array $events,
        ?string $description = null,
        array $params = [],
    ): WebhookEndpoint {
        return $this->requestResource(WebhookEndpoint::class, 'POST', $this->resourceUri(), $this->mergeNamed($params, [
            'url' => $url,
            'events' => $events,
            'description' => $description,
        ]));
    }

    /**
     * List webhook endpoints, newest first.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return PayrexCollection<WebhookEndpoint>
     *
     * @throws PayrexException
     */
    public function list(
        ?int $limit = null,
        ?string $before = null,
        ?string $after = null,
        ?string $url = null,
        ?string $description = null,
        array $params = [],
    ): PayrexCollection {
        return $this->requestList(WebhookEndpoint::class, $this->resourceUri(), $this->mergeNamed($params, [
            'limit' => $limit,
            'before' => $before,
            'after' => $after,
            'url' => $url,
            'description' => $description,
        ]));
    }

    /**
     * Get a page of webhook endpoints as a Laravel cursor paginator, reading the cursor from the current request.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @param  array<string, mixed>  $options  Paginator options: path, query, fragment, cursorName, cursor
     * @return PayrexCursorPaginator<WebhookEndpoint>
     *
     * @throws PayrexException
     */
    public function paginate(
        int $perPage = 10,
        ?string $url = null,
        ?string $description = null,
        array $params = [],
        array $options = [],
    ): PayrexCursorPaginator {
        return $this->requestPage(WebhookEndpoint::class, $this->resourceUri(), $perPage, $this->mergeNamed($params, [
            'url' => $url,
            'description' => $description,
        ]), $options);
    }

    /**
     * Iterate over every webhook endpoint, requesting the next page of $chunkSize only when iteration reaches it.
     *
     * A failed request throws its PayrexException while the collection is iterated, not when lazy() is called.
     *
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     * @return LazyCollection<int, WebhookEndpoint>
     */
    public function lazy(
        int $chunkSize = 100,
        ?string $url = null,
        ?string $description = null,
        array $params = [],
    ): LazyCollection {
        return $this->requestLazy(WebhookEndpoint::class, $this->resourceUri(), $chunkSize, $this->mergeNamed($params, [
            'url' => $url,
            'description' => $description,
        ]));
    }

    /**
     * Retrieve a webhook endpoint by ID.
     *
     * @throws PayrexException
     */
    public function retrieve(WebhookEndpoint|string $id): WebhookEndpoint
    {
        return $this->requestResource(WebhookEndpoint::class, 'GET', $this->path($id));
    }

    /**
     * Update a webhook endpoint.
     *
     * @param  array<int, WebhookEventType|string>|null  $events
     * @param  array<string, mixed>  $params  Parameters PayRex accepts that have no named argument yet
     *
     * @throws PayrexException
     */
    public function update(
        WebhookEndpoint|string $id,
        ?string $url = null,
        ?array $events = null,
        ?string $description = null,
        array $params = [],
    ): WebhookEndpoint {
        return $this->requestResource(WebhookEndpoint::class, 'PUT', $this->path($id), $this->mergeNamed($params, [
            'url' => $url,
            'events' => $events,
            'description' => $description,
        ]));
    }

    /**
     * Delete a webhook endpoint.
     *
     * @throws PayrexException
     */
    public function delete(WebhookEndpoint|string $id): DeletedResource
    {
        return $this->requestResource(DeletedResource::class, 'DELETE', $this->path($id));
    }

    /**
     * Enable a webhook endpoint.
     *
     * @throws PayrexException
     */
    public function enable(WebhookEndpoint|string $id): WebhookEndpoint
    {
        return $this->requestResource(WebhookEndpoint::class, 'POST', $this->path($id, 'enable'));
    }

    /**
     * Disable a webhook endpoint.
     *
     * @throws PayrexException
     */
    public function disable(WebhookEndpoint|string $id): WebhookEndpoint
    {
        return $this->requestResource(WebhookEndpoint::class, 'POST', $this->path($id, 'disable'));
    }
}
