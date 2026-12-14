<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Testing\WebhookPayload;
use LegionHQ\LaravelPayrex\WebhookSignature;

it('verifies a valid test signature', function () {
    $payload = '{"type":"test"}';
    $header = buildWebhookSignature($payload, 'whsk_test');

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test');
})->throwsNoExceptions();

it('verifies a valid live signature', function () {
    $payload = '{"type":"live"}';
    $header = buildWebhookSignature($payload, 'whsk_live', useLive: true);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_live');
})->throwsNoExceptions();

it('throws on invalid header format', function () {
    WebhookSignature::verifyHeader('{}', 'invalid-header-no-timestamp', 'whsk_test');
})->throws(WebhookVerificationException::class, 'Unable to parse Payrex-Signature header.');

it('throws on tampered signature', function () {
    $timestamp = time();
    $header = "t={$timestamp},te=tampered,li=";

    WebhookSignature::verifyHeader('{"type":"test"}', $header, 'whsk_test');
})->throws(WebhookVerificationException::class, 'Webhook signature does not match the expected signature.');

it('throws on expired timestamp', function () {
    $payload = '{"type":"test"}';
    $expiredTimestamp = time() - 600;
    $header = buildWebhookSignature($payload, 'whsk_test', $expiredTimestamp);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 300);
})->throws(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');

it('throws when both signatures are empty', function () {
    $timestamp = time();
    $header = "t={$timestamp},te=,li=";

    WebhookSignature::verifyHeader('{"type":"test"}', $header, 'whsk_test');
})->throws(WebhookVerificationException::class, 'Unable to parse Payrex-Signature header.');

it('skips timestamp check when tolerance is zero', function () {
    $payload = '{"type":"test"}';
    $oldTimestamp = 1000000;
    $header = buildWebhookSignature($payload, 'whsk_test', $oldTimestamp);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 0);
})->throwsNoExceptions();

it('uses the default tolerance when it is negative', function () {
    $payload = '{"type":"test"}';

    WebhookSignature::verifyHeader($payload, buildWebhookSignature($payload, 'whsk_test', time()), 'whsk_test', tolerance: -5);

    expect(fn () => WebhookSignature::verifyHeader($payload, buildWebhookSignature($payload, 'whsk_test', time() - 400), 'whsk_test', tolerance: -5))
        ->toThrow(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');
});

it('throws when secret is empty', function () {
    $payload = '{"type":"test"}';
    $header = 't=123,te=abc,li=';

    WebhookSignature::verifyHeader($payload, $header, '');
})->throws(MissingWebhookSecretException::class, 'PayRex webhook secret is empty. Set PAYREX_WEBHOOK_SECRET in your .env file.');

it('throws when timestamp is non-numeric', function () {
    $header = 't=abc,te=somesig,li=';

    WebhookSignature::verifyHeader('{}', $header, 'whsk_test');
})->throws(WebhookVerificationException::class, 'Unable to parse Payrex-Signature header.');

it('parses header without spaces after commas', function () {
    $payload = '{"type":"test"}';
    $timestamp = time();
    $signature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsk_test');
    $header = "t={$timestamp},te={$signature},li=";

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test');
})->throwsNoExceptions();

it('verifies when both test and live signatures are present and test matches', function () {
    $payload = '{"type":"test"}';
    $timestamp = time();
    $testSignature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsk_test');
    $header = "t={$timestamp},te={$testSignature},li=nonmatching_live_sig";

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test');
})->throwsNoExceptions();

it('verifies when both test and live signatures are present and live matches', function () {
    $payload = '{"type":"live"}';
    $timestamp = time();
    $liveSignature = hash_hmac('sha256', $timestamp.'.'.$payload, 'whsk_live');
    $header = "t={$timestamp},te=nonmatching_test_sig,li={$liveSignature}";

    WebhookSignature::verifyHeader($payload, $header, 'whsk_live');
})->throwsNoExceptions();

it('rejects when both signatures are present but neither matches', function () {
    $timestamp = time();
    $header = "t={$timestamp},te=wrong_test_sig,li=wrong_live_sig";

    WebhookSignature::verifyHeader('{"type":"test"}', $header, 'whsk_test');
})->throws(WebhookVerificationException::class, 'Webhook signature does not match the expected signature.');

it('accepts a signature exactly as old as the tolerance', function () {
    Carbon::setTestNow('2026-12-16 10:00:00');
    $payload = '{"type":"test"}';
    $header = buildWebhookSignature($payload, 'whsk_test', Carbon::now()->getTimestamp() - 300);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 300);
})->throwsNoExceptions();

it('refuses a signature one second older than the tolerance', function () {
    Carbon::setTestNow('2026-12-16 10:00:00');
    $payload = '{"type":"test"}';
    $header = buildWebhookSignature($payload, 'whsk_test', Carbon::now()->getTimestamp() - 301);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 300);
})->throws(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');

it('measures the age of a signature with the application clock, so a test can travel in time', function () {
    $payload = '{"type":"test"}';
    $header = WebhookPayload::signature($payload, 'whsk_test');

    $this->travel(301)->seconds();

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 300);
})->throws(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');

it('parses a header with spaces after the commas', function () {
    $payload = '{"type":"test"}';
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsk_test');

    WebhookSignature::verifyHeader($payload, "t={$timestamp}, te={$signature}, li=", 'whsk_test');
})->throwsNoExceptions();

it('refuses an empty header as a missing one', function (string $header) {
    WebhookSignature::verifyHeader('{"type":"test"}', $header, 'whsk_test');
})->with(['empty' => '', 'blank' => '  '])->throws(WebhookVerificationException::class, 'Missing Payrex-Signature header.');

it('rejects a future timestamp outside the tolerance window', function () {
    Carbon::setTestNow('2026-12-16 10:00:00');
    $payload = '{"type":"test"}';
    $header = buildWebhookSignature($payload, 'whsk_test', Carbon::now()->getTimestamp() + 301);

    WebhookSignature::verifyHeader($payload, $header, 'whsk_test', tolerance: 300);
})->throws(WebhookVerificationException::class, 'Webhook timestamp is outside the tolerance zone.');

it('rejects an overflowing numeric timestamp header', function () {
    $payload = '{"type":"test"}';
    $overflow = '99999999999999999999999999999';
    $signature = hash_hmac('sha256', "{$overflow}.{$payload}", 'whsk_test');

    WebhookSignature::verifyHeader($payload, "t={$overflow},te={$signature},li=", 'whsk_test', tolerance: 300);
})->throws(WebhookVerificationException::class, 'Unable to parse Payrex-Signature header.');

it('supports multiple secrets as an array or comma-separated string for zero-downtime rotation', function () {
    $payload = '{"type":"test"}';
    $oldHeader = buildWebhookSignature($payload, 'whsk_old');
    $newHeader = buildWebhookSignature($payload, 'whsk_new');

    WebhookSignature::verifyHeader($payload, $oldHeader, ['whsk_new', 'whsk_old']);
    WebhookSignature::verifyHeader($payload, $newHeader, ['whsk_new', 'whsk_old']);
    WebhookSignature::verifyHeader($payload, $oldHeader, 'whsk_new, whsk_old');
    WebhookSignature::verifyHeader($payload, $newHeader, 'whsk_new, whsk_old');
})->throwsNoExceptions();
