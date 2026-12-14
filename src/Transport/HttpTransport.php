<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use Composer\InstalledVersions;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * @internal
 */
final class HttpTransport implements Transport
{
    /**
     * Create a new HTTP transport instance.
     */
    public function __construct(
        protected readonly string $secretKey,
        protected readonly string $baseUrl = 'https://api.payrexhq.com',
        protected readonly int $timeout = 30,
        protected readonly int $connectTimeout = 30,
        protected readonly int $retries = 0,
        protected readonly int $retryDelay = 100,
    ) {
        if ($baseUrl === '') {
            throw new InvalidArgumentException('PayRex API base URL cannot be empty.');
        }
    }

    /**
     * Create a copy of the transport that authenticates with the given secret key.
     */
    public function withSecretKey(string $secretKey): self
    {
        if ($secretKey === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        return new self($secretKey, $this->baseUrl, $this->timeout, $this->connectTimeout, $this->retries, $this->retryDelay);
    }

    /**
     * Send a request to the PayRex API and return the decoded response body.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $uri, array $params = []): array
    {
        if ($this->secretKey === '') {
            throw MissingSecretKeyException::forRequest();
        }

        $method = RequestGuard::method($method);
        RequestGuard::path($uri);

        $params = FormEncoder::normalize($params);
        $pending = $this->newRequest();

        try {
            $response = match ($method) {
                'GET' => $this->get($pending, $uri, $params),
                'POST' => $this->withEncodedBody($pending, $params)->post($uri, $params),
                'PUT' => $this->withEncodedBody($pending, $params)->put($uri, $params),
                'DELETE' => $this->withEncodedBody($pending, $params)->delete($uri, $params),
            };
        } catch (ConnectionException $exception) {
            throw new ApiConnectionException("Could not connect to PayRex: {$exception->getMessage()}", previous: $exception);
        }

        return $this->handleResponse($response);
    }

    /**
     * Send a GET request, retrying transient failures and keeping a query string the URI already has.
     *
     * Guzzle replaces the URI's query string with the query option, so the
     * option is only used when the URI has none.
     *
     * @param  array<string, mixed>  $params
     */
    protected function get(PendingRequest $pending, string $uri, array $params): Response
    {
        $this->retryTransientFailures($pending);

        if ($params === []) {
            return $pending->get($uri);
        }

        $params = FormEncoder::booleansAsText($params);

        if (! str_contains($uri, '?')) {
            return $pending->get($uri, $params);
        }

        $query = http_build_query($params);

        return $pending->get("{$uri}&{$query}");
    }

    /**
     * Replace the body Laravel builds with the encoder's output, keeping Content-Length in step with it.
     *
     * The original parameters still go to Laravel's HTTP client, so
     * Http::fake() assertions keep seeing typed values.
     *
     * @param  array<string, mixed>  $params
     */
    protected function withEncodedBody(PendingRequest $pending, array $params): PendingRequest
    {
        if ($params === []) {
            return $pending;
        }

        $body = FormEncoder::encode($params);

        return $pending->withRequestMiddleware(
            fn (RequestInterface $request): RequestInterface => $request
                ->withBody(Utils::streamFor($body))
                ->withHeader('Content-Length', (string) strlen($body)),
        );
    }

    /**
     * Build a new HTTP request with authentication and encoding.
     *
     * Redirects are not followed: following one would resend the secret key
     * to the new location and turn a POST into a GET.
     */
    protected function newRequest(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withoutRedirecting()
            ->withBasicAuth($this->secretKey, '')
            ->asForm()
            ->acceptJson()
            ->withUserAgent($this->userAgent())
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);
    }

    /**
     * Get the user agent, with the package version when Composer knows it, so PayRex can tell which version sent a request.
     */
    protected function userAgent(): string
    {
        $phpVersion = PHP_VERSION;

        $packageVersion = InstalledVersions::isInstalled('legionhq/laravel-payrex')
            ? InstalledVersions::getPrettyVersion('legionhq/laravel-payrex')
            : null;

        if ($packageVersion === null) {
            return "laravel-payrex php/{$phpVersion}";
        }

        return "laravel-payrex/{$packageVersion} php/{$phpVersion}";
    }

    /**
     * Retry the request after server errors and connection failures.
     *
     * Only GET requests are retried: a failed write does not tell us
     * whether PayRex acted, and repeating it could charge twice.
     */
    protected function retryTransientFailures(PendingRequest $pending): void
    {
        if ($this->retries === 0) {
            return;
        }

        $pending->retry(
            $this->retries + 1,
            $this->retryDelay,
            fn (Throwable $exception): bool => match (true) {
                $exception instanceof ConnectionException => true,
                $exception instanceof RequestException => $exception->response->serverError(),
                default => false,
            },
            throw: false,
        );
    }

    /**
     * Return the decoded body of a successful response or throw a typed exception.
     *
     * @return array<array-key, mixed>
     */
    protected function handleResponse(Response $response): array
    {
        $body = $response->json();
        $body = is_array($body) ? $body : [];

        if ($response->successful()) {
            return $body;
        }

        $requestId = $response->header('X-Request-Id');

        throw PayrexApiException::create($body, $response->status(), $requestId === '' ? null : $requestId);
    }
}
