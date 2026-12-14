<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use Carbon\CarbonImmutable;
use Composer\InstalledVersions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use SensitiveParameter;
use Throwable;

/**
 * @internal
 */
final class HttpTransport implements Transport
{
    protected readonly string $secretKey;

    protected readonly string $baseUrl;

    protected readonly int $timeout;

    protected readonly int $connectTimeout;

    protected readonly int $retries;

    protected readonly int $retryDelay;

    /**
     * Create a new HTTP transport instance.
     */
    public function __construct(
        #[SensitiveParameter]
        string $secretKey,
        string $baseUrl = 'https://api.payrexhq.com',
        int $timeout = 30,
        int $connectTimeout = 30,
        int $retries = 0,
        int $retryDelay = 100,
    ) {
        if (trim($baseUrl) === '') {
            throw new InvalidArgumentException('PayRex API base URL cannot be empty.');
        }

        $this->secretKey = trim($secretKey);
        $this->baseUrl = trim($baseUrl);
        $this->timeout = max(1, $timeout);
        $this->connectTimeout = max(1, $connectTimeout);
        $this->retries = max(0, $retries);
        $this->retryDelay = max(0, $retryDelay);
    }

    /**
     * Create a copy of the transport that authenticates with the given secret key.
     */
    public function withSecretKey(#[SensitiveParameter] string $secretKey): self
    {
        if (trim($secretKey) === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        return new self(trim($secretKey), $this->baseUrl, $this->timeout, $this->connectTimeout, $this->retries, $this->retryDelay);
    }

    /**
     * Determine whether this transport authenticates with a live-mode secret key.
     */
    public function isLiveMode(): bool
    {
        return str_starts_with($this->secretKey, 'sk_live_');
    }

    /**
     * Determine whether this transport authenticates with a test-mode secret key.
     */
    public function isTestMode(): bool
    {
        return str_starts_with($this->secretKey, 'sk_test_');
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
                'POST' => $this->withFormBody($pending, $params)->post($uri),
                'PUT' => $this->withFormBody($pending, $params)->put($uri),
                'DELETE' => $pending->delete($this->appendQuery($uri, $params)),
            };
        } catch (ConnectionException $exception) {
            throw ApiConnectionException::fromException($exception);
        }

        return $this->handleResponse($response, $method, $uri);
    }

    /**
     * Send a GET request, retrying transient failures and keeping any existing query string on the URI.
     *
     * @param  array<string, mixed>  $params
     */
    protected function get(PendingRequest $pending, string $uri, array $params): Response
    {
        $this->retryTransientFailures($pending);

        return $pending->get($this->appendQuery($uri, $params));
    }

    /**
     * Append normalized FormEncoder parameters onto a URI's query string.
     *
     * @param  array<string, mixed>  $params
     */
    protected function appendQuery(string $uri, array $params): string
    {
        if ($params === []) {
            return $uri;
        }

        $query = FormEncoder::encodeNormalized($params);

        if ($query === '') {
            return $uri;
        }

        $separator = str_contains($uri, '?')
            ? (str_ends_with($uri, '?') || str_ends_with($uri, '&') ? '' : '&')
            : '?';

        return "{$uri}{$separator}{$query}";
    }

    /**
     * Attach a single-pass application/x-www-form-urlencoded body encoded by FormEncoder.
     *
     * Always sets the form body format even when empty so Laravel's PendingRequest
     * never falls back to its default JSON encoder (which would transmit `[]` with
     * `Content-Type: application/json` on parameterless endpoints such as cancel/finalize).
     *
     * @param  array<string, mixed>  $params
     */
    protected function withFormBody(PendingRequest $pending, array $params): PendingRequest
    {
        $body = $params === [] ? '' : FormEncoder::encodeNormalized($params);

        return $pending->withBody($body, 'application/x-www-form-urlencoded');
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
     * Retry the request after server errors, timeouts (408), rate limits (429), and connection failures with exponential backoff.
     *
     * Only GET requests are retried: a failed write does not tell us
     * whether PayRex acted, and repeating it could charge twice.
     */
    protected function retryTransientFailures(PendingRequest $pending): void
    {
        if ($this->retries <= 0) {
            return;
        }

        $pending->retry(
            $this->retries + 1,
            fn (int $attempt, mixed $exception): int => $this->retryDelayMs($attempt, $exception),
            fn (?Throwable $exception): bool => match (true) {
                $exception instanceof ConnectionException => true,
                $exception instanceof RequestException => $exception->response->serverError() || in_array($exception->response->status(), [408, 429], true),
                default => false,
            },
            throw: false,
        );
    }

    /**
     * Calculate the retry delay in milliseconds, honoring Retry-After headers and applying exponential backoff with jitter.
     */
    protected function retryDelayMs(int $attempt, mixed $exception): int
    {
        if ($this->retryDelay <= 0) {
            return 0;
        }

        if ($exception instanceof RequestException && in_array($exception->response->status(), [429, 503], true)) {
            $retryAfterMs = $this->parseRetryAfterMs($exception->response->header('Retry-After'));

            if ($retryAfterMs !== null) {
                return $retryAfterMs;
            }
        }

        $exponent = min(max(0, $attempt - 1), 16);
        $exponential = min($this->retryDelay * (2 ** $exponent), 30_000);
        $jitterMax = max(1, intdiv($exponential, 4));

        return min($exponential + random_int(0, $jitterMax), 30_000);
    }

    /**
     * Parse a Retry-After header (seconds or RFC 9110 HTTP-date) into milliseconds, capped at 30 seconds.
     */
    protected function parseRetryAfterMs(string $header): ?int
    {
        $seconds = $this->parseRetryAfterSeconds($header);

        if ($seconds === null) {
            return null;
        }

        return min($seconds, 30) * 1000;
    }

    /**
     * Parse a Retry-After header (delay-seconds or RFC 9110 HTTP-date) into whole seconds.
     */
    protected function parseRetryAfterSeconds(string $header): ?int
    {
        $trimmed = trim($header);

        if ($trimmed === '') {
            return null;
        }

        if (ctype_digit($trimmed)) {
            $digits = ltrim($trimmed, '0');

            if ($digits === '') {
                return 0;
            }

            $seconds = filter_var($digits, FILTER_VALIDATE_INT);

            return $seconds === false ? PHP_INT_MAX : $seconds;
        }

        $now = CarbonImmutable::now()->getTimestamp();
        $timestamp = strtotime($trimmed, $now);

        if ($timestamp === false) {
            return null;
        }

        return max(0, $timestamp - $now);
    }

    /**
     * Redact the secret key from debug output such as var_dump(), dd(), and exception renderers.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'secretKey' => $this->secretKey !== '' ? '[REDACTED]' : '',
            'baseUrl' => $this->baseUrl,
            'timeout' => $this->timeout,
            'connectTimeout' => $this->connectTimeout,
            'retries' => $this->retries,
            'retryDelay' => $this->retryDelay,
        ];
    }

    /**
     * Return the decoded body of a successful response or throw a typed exception.
     *
     * Decodes JSON directly rather than via Response::json() so a host application
     * setting Response::$defaultJsonDecodingFlags = JSON_THROW_ON_ERROR cannot leak
     * raw JsonException errors on empty or non-JSON bodies.
     *
     * @return array<array-key, mixed>
     */
    protected function handleResponse(Response $response, string $method, string $uri): array
    {
        $rawBody = trim($response->body());
        $decoded = $rawBody === '' ? null : json_decode($rawBody, true);
        $invalidJson = $rawBody !== '' && json_last_error() !== JSON_ERROR_NONE;

        if ($response->successful()) {
            if ($rawBody === '') {
                return [];
            }

            if ($invalidJson || ! is_array($decoded)) {
                throw UnexpectedResponseException::forInvalidJson($method, $uri);
            }

            return $decoded;
        }

        $body = is_array($decoded) ? $decoded : [];
        $requestId = $response->header('X-Request-Id');
        $retryAfter = $response->status() === 429
            ? $this->parseRetryAfterSeconds($response->header('Retry-After'))
            : null;

        throw PayrexApiException::create($body, $response->status(), $requestId === '' ? null : $requestId, $retryAfter);
    }
}
