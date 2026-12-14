<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use Composer\InstalledVersions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LegionHQ\LaravelPayrex\Exceptions\ApiConnectionException;
use LegionHQ\LaravelPayrex\Exceptions\MissingSecretKeyException;
use LegionHQ\LaravelPayrex\Exceptions\PayrexApiException;
use LegionHQ\LaravelPayrex\Exceptions\UnexpectedResponseException;
use SensitiveParameter;
use SensitiveParameterValue;
use Throwable;

/**
 * @internal
 */
final class HttpTransport implements Transport
{
    /** A plain string would show in an export and end up in the database with a queued job. */
    protected readonly SensitiveParameterValue $secretKey;

    protected readonly string $baseUrl;

    public function __construct(
        #[SensitiveParameter]
        string $secretKey,
        string $baseUrl = 'https://api.payrexhq.com',
        protected readonly int $timeout = 30,
        protected readonly int $connectTimeout = 30,
        protected readonly int $retries = 0,
        protected readonly int $retryDelay = 100,
    ) {
        $baseUrl = trim($baseUrl);

        // cURL would send a URL without a scheme, and the secret key with it, over plain HTTP
        if (! Str::isUrl($baseUrl, ['https', 'http'])) {
            throw new InvalidArgumentException("PayRex API base URL must be a full URL, such as https://api.payrexhq.com; [{$baseUrl}] given.");
        }

        if (min($timeout, $connectTimeout, $retries, $retryDelay) < 0) {
            throw new InvalidArgumentException('PayRex timeouts, retries and retry delay must be 0 or more.');
        }

        $this->secretKey = new SensitiveParameterValue(trim($secretKey));
        $this->baseUrl = $baseUrl;
    }

    public function withSecretKey(#[SensitiveParameter] string $secretKey): self
    {
        if (trim($secretKey) === '') {
            throw new InvalidArgumentException('PayRex secret key cannot be empty.');
        }

        return new self($secretKey, $this->baseUrl, $this->timeout, $this->connectTimeout, $this->retries, $this->retryDelay);
    }

    public function isLiveMode(): bool
    {
        return str_starts_with($this->secretKey(), 'sk_live_');
    }

    public function isTestMode(): bool
    {
        return str_starts_with($this->secretKey(), 'sk_test_');
    }

    /**
     * Send a request to the PayRex API and return the decoded response body.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     */
    public function request(string $method, string $uri, array $params = []): array
    {
        if ($this->secretKey() === '') {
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
                'DELETE' => $pending->delete($this->withQuery($uri, $params)),
            };
        } catch (ConnectionException $exception) {
            throw ApiConnectionException::noResponse($exception->getMessage());
        } catch (RequestException $exception) {
            // Laravel throws this itself for an error response whose body arrives cut off or badly compressed
            $response = $exception->response;
        }

        return $this->handleResponse($response, $method, $uri);
    }

    /**
     * Get the installed version of this package, or `unknown` in a fork with another name.
     */
    public static function packageVersion(): string
    {
        return InstalledVersions::isInstalled('legionhq/laravel-payrex')
            ? (string) InstalledVersions::getPrettyVersion('legionhq/laravel-payrex')
            : 'unknown';
    }

    /**
     * Send a GET request, and send it again after a temporary failure.
     *
     * No other request is sent again: a failure does not tell whether PayRex acted on it, and repeating it could charge twice.
     *
     * @param  array<string, mixed>  $params
     */
    protected function get(PendingRequest $pending, string $uri, array $params): Response
    {
        return $pending
            ->retry($this->retries + 1, $this->retryDelay, $this->isTemporary(...), throw: false)
            ->get($this->withQuery($uri, $params));
    }

    /**
     * Determine whether sending the request again can help. For a redirect, which it does not see as an error, Laravel passes null.
     */
    protected function isTemporary(?Throwable $failure): bool
    {
        if ($failure instanceof RequestException) {
            return $failure->response->serverError() || in_array($failure->response->status(), [408, 429], true);
        }

        return $failure instanceof ConnectionException;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    protected function withQuery(string $uri, array $params): string
    {
        $query = FormEncoder::encodeNormalized($params);

        if ($query === '') {
            return $uri;
        }

        return $uri.(str_contains($uri, '?') ? '&' : '?').$query;
    }

    /**
     * Set the form body, also when it is empty: Laravel would send an empty list as JSON otherwise.
     *
     * @param  array<string, mixed>  $params
     */
    protected function withFormBody(PendingRequest $pending, array $params): PendingRequest
    {
        return $pending->withBody(FormEncoder::encodeNormalized($params), 'application/x-www-form-urlencoded');
    }

    /**
     * Build a new HTTP request with authentication and encoding.
     *
     * Redirects are not followed: following one would resend the secret key
     * to the new location and turn a POST into a GET.
     *
     * The key is added to the finished request, because withBasicAuth() passes it
     * to Guzzle as an argument, which ends up in the stack trace of a failed connection.
     */
    protected function newRequest(): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->withoutRedirecting()
            ->beforeSending(fn (Request $request) => $request->toPsrRequest()->withHeader('Authorization', 'Basic '.base64_encode("{$this->secretKey()}:")))
            ->acceptJson()
            ->withUserAgent($this->userAgent())
            ->timeout($this->timeout)
            ->connectTimeout($this->connectTimeout);
    }

    protected function secretKey(): string
    {
        /** @var string */
        return $this->secretKey->getValue();
    }

    /**
     * Get the user agent, so PayRex can tell which version sent a request.
     */
    protected function userAgent(): string
    {
        return 'laravel-payrex/'.self::packageVersion().' php/'.PHP_VERSION;
    }

    /**
     * Return the decoded body of a successful response or throw a typed exception.
     *
     * Decodes JSON directly rather than via Response::json() so a host application
     * setting Response::$defaultJsonDecodingFlags = JSON_THROW_ON_ERROR cannot leak
     * raw JsonException errors on empty or non-JSON bodies.
     *
     * The response is a sensitive parameter because it holds the request, and with it the secret key.
     *
     * @return array<array-key, mixed>
     */
    protected function handleResponse(#[SensitiveParameter] Response $response, string $method, string $uri): array
    {
        $rawBody = trim($response->body());
        $decoded = $rawBody === '' ? null : json_decode($rawBody, true);

        if ($response->successful()) {
            if ($rawBody === '') {
                return [];
            }

            if (! is_array($decoded)) {
                throw UnexpectedResponseException::forInvalidJson($method, $uri);
            }

            return $decoded;
        }

        $body = is_array($decoded) ? $decoded : [];

        throw PayrexApiException::create($body, $response->status(), $response->header('X-Request-Id') ?: null);
    }
}
