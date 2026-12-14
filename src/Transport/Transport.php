<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Transport;

use LegionHQ\LaravelPayrex\Exceptions\PayrexException;
use SensitiveParameter;

/**
 * @internal
 */
interface Transport
{
    /**
     * Send a request to the PayRex API and return the decoded response body.
     *
     * @param  array<string, mixed>  $params
     * @return array<array-key, mixed>
     *
     * @throws PayrexException
     */
    public function request(string $method, string $uri, array $params = []): array;

    /**
     * Create a copy of the transport that authenticates with the given secret key.
     */
    public function withSecretKey(#[SensitiveParameter] string $secretKey): self;

    /**
     * Determine whether this transport authenticates with a live-mode secret key.
     */
    public function isLiveMode(): bool;

    /**
     * Determine whether this transport authenticates with a test-mode secret key.
     */
    public function isTestMode(): bool;
}
