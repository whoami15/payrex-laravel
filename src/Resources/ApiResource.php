<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Data\PayrexCollection;
use LegionHQ\LaravelPayrex\Data\PayrexCursorPaginator;
use LegionHQ\LaravelPayrex\Data\PayrexObject;
use LegionHQ\LaravelPayrex\Exceptions\InvalidClientSecretException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use LegionHQ\LaravelPayrex\Exceptions\ResourceNotFoundException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use LegionHQ\LaravelPayrex\Transport\Transport;

abstract class ApiResource
{
    /**
     * Create a new API resource instance.
     */
    public function __construct(
        protected readonly Transport $transport,
        protected readonly string $defaultCurrency = 'PHP',
    ) {}

    /**
     * Get the base URI for this resource.
     */
    abstract protected function resourceUri(): string;

    /**
     * Build a path under this resource from IDs and action names.
     *
     * Every segment is URL-encoded and must not be empty, so an ID can
     * never point the request at a different endpoint.
     */
    protected function path(string ...$segments): string
    {
        $path = $this->resourceUri();

        foreach ($segments as $segment) {
            if (in_array($segment, ['', '.', '..'], true)) {
                throw new InvalidArgumentException("[{$segment}] is not a valid PayRex resource ID.");
            }

            $path .= '/'.rawurlencode($segment);
        }

        return $path;
    }

    /**
     * Send a request and hydrate the response as the given resource.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @param  array<string, mixed>  $params
     * @return TResource
     *
     * @throws PayrexException
     */
    protected function requestResource(string $class, string $method, string $uri, array $params = []): PayrexObject
    {
        return $this->hydrate($class, $this->transport->request($method, $uri, $params), $method, $uri);
    }

    /**
     * Hydrate a response as the given resource.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @param  array<array-key, mixed>  $response
     * @return TResource
     */
    protected function hydrate(string $class, array $response, string $method, string $uri): PayrexObject
    {
        try {
            return $class::from($response);
        } catch (InvalidArgumentException $exception) {
            throw UnexpectedResponseException::forRequest($method, $uri, $response, $exception);
        }
    }

    /**
     * Send a list request and hydrate each item as the given resource.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @param  array<string, mixed>  $params
     * @return PayrexCollection<TResource>
     *
     * @throws PayrexException
     */
    protected function requestList(string $class, string $uri, array $params = []): PayrexCollection
    {
        return new PayrexCollection($this->transport->request('GET', $uri, $params), $class);
    }

    /**
     * Send a list request for one page of a Laravel cursor paginator.
     *
     * The cursor is read from the current request's query string, under the
     * `cursorName` option (`cursor` by default), and sent as PayRex's
     * `after` or `before` parameter.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $options
     * @return PayrexCursorPaginator<TResource>
     *
     * @throws PayrexException
     */
    protected function requestPage(string $class, string $uri, int $perPage, array $params, array $options): PayrexCursorPaginator
    {
        $cursorName = $options['cursorName'] ?? null;
        $cursor = CursorPaginator::resolveCurrentCursor(is_string($cursorName) ? $cursorName : 'cursor');

        $params['limit'] = $perPage;

        if ($cursor !== null) {
            $direction = $cursor->pointsToNextItems() ? 'after' : 'before';

            $params[$direction] = $cursor->parameter('id');
        }

        $options['path'] ??= Paginator::resolveCurrentPath();

        return $this->requestList($class, $uri, $params)->toCursorPaginator($perPage, $cursor, $options);
    }

    /**
     * Retrieve the resource a client secret belongs to, refusing a secret that does not match it.
     *
     * A client secret is the resource's ID followed by `_secret_` and a
     * random part, so the ID can be read from it; comparing the whole
     * secret proves the caller was given it rather than guessed an ID.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @return TResource
     *
     * @throws PayrexException
     */
    protected function retrieveWithClientSecret(string $class, string $clientSecret): PayrexObject
    {
        $id = Str::before($clientSecret, '_secret_');

        if ($id === $clientSecret) {
            throw InvalidClientSecretException::malformed();
        }

        try {
            $path = $this->path($id);
        } catch (InvalidArgumentException) {
            throw InvalidClientSecretException::malformed();
        }

        // An unknown ID must fail like a wrong secret, or a guessed ID would reveal whether it exists.
        try {
            $resource = $this->requestResource($class, 'GET', $path);
        } catch (ResourceNotFoundException) {
            throw InvalidClientSecretException::mismatched();
        }

        $actualSecret = $resource['client_secret'];

        if (! is_string($actualSecret)) {
            throw InvalidClientSecretException::mismatched();
        }

        if (! hash_equals($actualSecret, $clientSecret)) {
            throw InvalidClientSecretException::mismatched();
        }

        return $resource;
    }

    /**
     * Merge the default currency into the given parameters.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    protected function withDefaultCurrency(array $params): array
    {
        $params['currency'] ??= $this->defaultCurrency;

        return $params;
    }

    /**
     * Merge named arguments over the extra parameters; named values win and nulls are not sent.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $named
     * @return array<string, mixed>
     */
    protected function mergeNamed(array $params, array $named): array
    {
        return [...$params, ...array_filter($named, fn (mixed $value): bool => $value !== null)];
    }
}
