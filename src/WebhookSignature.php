<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use SensitiveParameter;

/** @internal Used by VerifyWebhookSignature middleware and PayrexClient. */
final class WebhookSignature
{
    protected const int DEFAULT_TOLERANCE = 300;

    /**
     * Verify a webhook signature header against one or more expected HMAC-SHA256 secrets.
     *
     * Accepts a single secret or a list of secrets to support zero-downtime
     * secret rotation. The timestamp check enforces symmetry so both stale and
     * far-future timestamps outside the tolerance window are rejected. Only a
     * tolerance of exactly 0 turns the check off; a negative one uses the default.
     *
     * @param  string|array<int, string>  $secret
     *
     * @throws MissingWebhookSecretException
     * @throws WebhookVerificationException
     */
    public static function verifyHeader(
        string $payload,
        string $signatureHeader,
        #[SensitiveParameter]
        string|array $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
    ): void {
        $secrets = self::normalizeSecrets($secret);

        if ($secrets === []) {
            throw MissingWebhookSecretException::forVerification();
        }

        if (trim($signatureHeader) === '') {
            throw WebhookVerificationException::missingHeader();
        }

        $parsed = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) === 2) {
                $parsed[trim($segments[0])] = trim($segments[1]);
            }
        }

        $timestamp = $parsed['t'] ?? throw WebhookVerificationException::invalidHeader();

        if (! ctype_digit($timestamp)) {
            throw WebhookVerificationException::invalidHeader();
        }

        $timestampInt = filter_var($timestamp, FILTER_VALIDATE_INT);

        if ($timestampInt === false) {
            throw WebhookVerificationException::invalidHeader();
        }

        $signatures = array_filter(
            [$parsed['te'] ?? '', $parsed['li'] ?? ''],
            fn (string $signature): bool => $signature !== '',
        );

        if ($signatures === []) {
            throw WebhookVerificationException::invalidHeader();
        }

        if (! self::matchesAnySecret($timestamp, $payload, $secrets, $signatures)) {
            throw WebhookVerificationException::invalidSignature();
        }

        if ($tolerance === 0) {
            return;
        }

        $allowedAge = $tolerance > 0 ? $tolerance : self::DEFAULT_TOLERANCE;

        if (abs(CarbonImmutable::now()->getTimestamp() - $timestampInt) > $allowedAge) {
            throw WebhookVerificationException::timestampOutsideTolerance();
        }
    }

    /**
     * Normalize one or more webhook secrets, trimming blanks and removing empty entries.
     *
     * @param  string|array<int, string>  $secret
     * @return list<string>
     */
    public static function normalizeSecrets(#[SensitiveParameter] string|array $secret): array
    {
        $candidates = is_array($secret) ? $secret : explode(',', $secret);

        return array_values(array_filter(array_map(trim(...), $candidates), fn (string $candidate): bool => $candidate !== ''));
    }

    /**
     * Determine whether any secret produces a signature matching one of the header signatures.
     *
     * @param  list<string>  $secrets
     * @param  array<int, string>  $signatures
     */
    protected static function matchesAnySecret(string $timestamp, string $payload, #[SensitiveParameter] array $secrets, array $signatures): bool
    {
        foreach ($secrets as $secret) {
            $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

            if (self::matchesAny($expectedSignature, $signatures)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether one of the signatures is the expected signature.
     *
     * @param  array<int, string>  $signatures
     */
    protected static function matchesAny(string $expectedSignature, array $signatures): bool
    {
        foreach ($signatures as $signature) {
            if (hash_equals($expectedSignature, $signature)) {
                return true;
            }
        }

        return false;
    }
}
