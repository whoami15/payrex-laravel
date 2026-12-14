<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex;

use Carbon\CarbonImmutable;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;

/** @internal Used by VerifyWebhookSignature middleware and PayrexClient. */
final class WebhookSignature
{
    /**
     * Verify a webhook signature header against the expected HMAC-SHA256 signature.
     *
     * @throws WebhookVerificationException
     */
    public static function verifyHeader(
        string $payload,
        string $signatureHeader,
        string $secret,
        int $tolerance = 300,
    ): void {
        if ($secret === '') {
            throw WebhookVerificationException::emptySecret();
        }

        if (trim($signatureHeader) === '') {
            throw WebhookVerificationException::missingHeader();
        }

        $parsed = [];

        foreach (explode(',', $signatureHeader) as $part) {
            $segments = explode('=', trim($part), 2);

            if (count($segments) === 2) {
                $parsed[$segments[0]] = $segments[1];
            }
        }

        $timestamp = $parsed['t'] ?? throw WebhookVerificationException::invalidHeader();

        if (! ctype_digit($timestamp)) {
            throw WebhookVerificationException::invalidHeader();
        }

        $signatures = array_filter(
            [$parsed['te'] ?? '', $parsed['li'] ?? ''],
            fn (string $signature): bool => $signature !== '',
        );

        if ($signatures === []) {
            throw WebhookVerificationException::invalidHeader();
        }

        $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

        if (! self::matchesAny($expectedSignature, $signatures)) {
            throw WebhookVerificationException::invalidSignature();
        }

        if ($tolerance <= 0) {
            return;
        }

        if (CarbonImmutable::now()->getTimestamp() - (int) $timestamp > $tolerance) {
            throw WebhookVerificationException::timestampOutsideTolerance();
        }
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
