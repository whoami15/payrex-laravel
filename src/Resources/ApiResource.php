<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Resources;

use Generator;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;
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
use SensitiveParameter;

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
     * Resolve a PayRex resource DTO or raw ID string into its string identifier.
     */
    protected function resolveId(PayrexObject|string $id): string
    {
        return $id instanceof PayrexObject ? $id->id : $id;
    }

    /**
     * Resolve a nullable PayRex resource DTO or raw ID string into a nullable string identifier.
     */
    protected function resolveNullableId(PayrexObject|string|null $id): ?string
    {
        return $id instanceof PayrexObject ? $id->id : $id;
    }

    /**
     * Build a path under this resource from IDs (or resource DTOs) and action names.
     *
     * Every segment is URL-encoded and must not be empty, whitespace-only,
     * control characters, backslashes, or traversal segments, so an ID can never
     * point the request at a different endpoint.
     */
    protected function path(PayrexObject|string ...$segments): string
    {
        $path = $this->resourceUri();

        foreach ($segments as $rawSegment) {
            $segment = $this->resolveId($rawSegment);

            if (
                trim($segment) === ''
                || in_array($segment, ['.', '..'], true)
                || str_contains($segment, '\\')
                || preg_match('/[\x00-\x1F\x7F]/', $segment) === 1
            ) {
                throw new InvalidArgumentException("[{$segment}] is not a valid PayRex resource ID.");
            }

            $encodedSegment = rawurlencode($segment);
            $path .= "/{$encodedSegment}";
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
     * Send a list request and hydrate each item as the given resource; a body without a `data` list is refused.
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
        $response = $this->transport->request('GET', $uri, $params);
        $items = $response['data'] ?? null;

        if (! is_array($items) || ! array_is_list($items)) {
            throw UnexpectedResponseException::forList('GET', $uri, $response);
        }

        return new PayrexCollection($response, $class);
    }

    /**
     * Iterate over every item of a list, requesting a page only when iteration reaches it.
     *
     * Each page is requested with `after` set to the last ID of the page
     * before it, so `->take()` or `->first()` stop requesting early. Items
     * are yielded one by one, not with `yield from`, so their keys run on
     * across pages instead of starting at 0 again. A page that says more
     * items follow without a new last ID throws, rather than requesting
     * the same page forever.
     *
     * @template TResource of PayrexObject
     *
     * @param  class-string<TResource>  $class
     * @param  array<string, mixed>  $params
     * @return LazyCollection<int, TResource>
     */
    protected function requestLazy(string $class, string $uri, int $chunkSize, array $params): LazyCollection
    {
        if ($chunkSize < 1) {
            throw new InvalidArgumentException("The chunk size must be at least 1; {$chunkSize} given.");
        }

        if (array_key_exists('before', $params) && $params['before'] !== null) {
            throw new InvalidArgumentException('The "before" cursor is not supported by lazy(); pass "after" to start forward iteration from an ID.');
        }

        return LazyCollection::make(function () use ($class, $uri, $chunkSize, $params): Generator {
            $params['limit'] = $chunkSize;
            $cursor = is_string($params['after'] ?? null) ? $params['after'] : null;

            while (true) {
                $page = $this->requestList($class, $uri, $params);

                foreach ($page->data as $item) {
                    yield $item;
                }

                if (! $page->hasMore) {
                    return;
                }

                $lastId = $page->last()?->id;

                if ($lastId === null || $lastId === $cursor) {
                    throw UnexpectedResponseException::forStalledList($uri, $lastId, $page->jsonSerialize());
                }

                $cursor = $lastId;
                $params['after'] = $lastId;
            }
        });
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
        if ($perPage < 1) {
            throw new InvalidArgumentException("The per-page count must be at least 1; {$perPage} given.");
        }

        $rawCursorName = $options['cursorName'] ?? null;
        $cursorName = is_string($rawCursorName) && $rawCursorName !== '' ? $rawCursorName : 'cursor';
        $cursor = $this->resolveCursor($options, $cursorName);

        $params['limit'] = $perPage;

        if ($cursor !== null) {
            $cursorId = $this->cursorId($cursor);

            if ($cursorId !== null) {
                $direction = $cursor->pointsToNextItems() ? 'after' : 'before';

                unset($params['after'], $params['before']);
                $params[$direction] = $cursorId;
            } else {
                $cursor = null;
            }
        }

        /** @var array<string, mixed> $paginatorOptions */
        $paginatorOptions = Arr::only($options, ['path', 'query', 'fragment', 'cursorName']);
        $paginatorOptions['cursorName'] = $cursorName;
        $paginatorOptions['path'] ??= Paginator::resolveCurrentPath();

        return $this->requestList($class, $uri, $params)->toCursorPaginator($perPage, $cursor, $paginatorOptions);
    }

    /**
     * Resolve the current pagination cursor from explicit options or the active request.
     *
     * @param  array<string, mixed>  $options
     */
    protected function resolveCursor(array $options, string $cursorName): ?Cursor
    {
        if (array_key_exists('cursor', $options)) {
            $explicit = $options['cursor'];

            if ($explicit instanceof Cursor) {
                return $explicit;
            }

            if (is_string($explicit)) {
                return Cursor::fromEncoded($explicit);
            }

            return null;
        }

        return CursorPaginator::resolveCurrentCursor($cursorName);
    }

    /**
     * Extract a valid non-empty string ID from a cursor without throwing on malformed cursors.
     */
    protected function cursorId(Cursor $cursor): ?string
    {
        $parameters = $cursor->toArray();
        $id = $parameters['id'] ?? null;

        if (is_int($id)) {
            return (string) $id;
        }

        if (! is_string($id)) {
            return null;
        }

        $trimmed = trim($id);

        return $trimmed === '' ? null : $trimmed;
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
    protected function retrieveWithClientSecret(
        string $class,
        #[SensitiveParameter]
        string $clientSecret,
        ?string $expectedPrefix = null,
    ): PayrexObject {
        $id = Str::before($clientSecret, '_secret_');
        $secretSuffix = Str::after($clientSecret, '_secret_');

        if (
            $id === $clientSecret
            || trim($secretSuffix) === ''
            || ($expectedPrefix !== null && (! str_starts_with($id, $expectedPrefix) || $id === $expectedPrefix))
            || preg_match('/^[A-Za-z0-9_-]+$/', $id) !== 1
        ) {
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
     * Uses array_replace() so any numeric keys in $params are preserved rather than reindexed.
     *
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $named
     * @return array<string, mixed>
     */
    protected function mergeNamed(array $params, array $named): array
    {
        return array_replace($params, array_filter($named, fn (mixed $value): bool => $value !== null));
    }
}
