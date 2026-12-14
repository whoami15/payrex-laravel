<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use LegionHQ\LaravelPayrex\Exceptions\MissingWebhookSecretException;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\Middleware\VerifyWebhookSignature;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

it('rejects signature with fewer than 3 parts', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => 't=123,te=abc',
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class);

it('rejects a tampered signature', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test');
    $payload = '{"type":"test"}';
    $timestamp = time();

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => "t={$timestamp},te=tampered_signature_value,li=",
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class);

it('rejects an expired timestamp', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test', tolerance: 300);
    $payload = '{"type":"test"}';
    $expiredTimestamp = time() - 600;
    $signature = hash_hmac('sha256', $expiredTimestamp.'.'.$payload, 'whsk_test');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => "t={$expiredTimestamp},te={$signature},li=",
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class);

it('accepts a valid signature with tolerance zero regardless of timestamp', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test', tolerance: 0);
    $payload = '{"type":"test"}';
    $oldTimestamp = 1000000;
    $signature = hash_hmac('sha256', $oldTimestamp.'.'.$payload, 'whsk_test');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => "t={$oldTimestamp},te={$signature},li=",
    ], $payload);

    $response = $middleware->handle($request, fn () => new Response('OK'));

    expect($response->getStatusCode())->toBe(200);
});

it('accepts a valid test signature', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test');
    $payload = '{"type":"test"}';
    $header = buildWebhookSignature($payload, 'whsk_test');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => $header,
    ], $payload);

    $response = $middleware->handle($request, fn () => new Response('OK'));

    expect($response->getStatusCode())->toBe(200);
});

it('accepts a valid live signature', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_live');
    $payload = '{"type":"live_event"}';
    $header = buildWebhookSignature($payload, 'whsk_live', useLive: true);

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => $header,
    ], $payload);

    $response = $middleware->handle($request, fn () => new Response('OK'));

    expect($response->getStatusCode())->toBe(200);
});

it('rejects when no signature header is present', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], '{"type":"test"}');

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class, 'Missing Payrex-Signature header.');

it('throws a reportable exception when the webhook secret is empty', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: '');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_test'),
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(MissingWebhookSecretException::class, 'PayRex webhook secret is empty. Set PAYREX_WEBHOOK_SECRET in your .env file.');

it('rejects a request without a signature header before checking the secret', function () {
    $middleware = new VerifyWebhookSignature(webhookSecret: '');

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
    ], '{"type":"test"}');

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class, 'Missing Payrex-Signature header.');

it('verifies with the secret from the resolver', function () {
    VerifyWebhookSignature::resolveSecretUsing(fn (Request $request): string => 'whsk_tenant_'.$request->query('tenant'));
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_configured');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook?tenant=acme', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_tenant_acme'),
    ], $payload);

    expect($middleware->handle($request, fn () => new Response('OK'))->getContent())->toBe('OK');
});

it('rejects a signature made with the configured secret when a resolver is set', function () {
    VerifyWebhookSignature::resolveSecretUsing(fn (): string => 'whsk_tenant');
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_configured');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_configured'),
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class);

it('throws when the resolver returns an empty secret', function () {
    VerifyWebhookSignature::resolveSecretUsing(fn (): string => '');
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_configured');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_configured'),
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(MissingWebhookSecretException::class, 'PayRex webhook secret is empty. Set PAYREX_WEBHOOK_SECRET in your .env file.');

it('goes back to the configured secret when the resolver is cleared', function () {
    VerifyWebhookSignature::resolveSecretUsing(fn (): string => 'whsk_tenant');
    VerifyWebhookSignature::resolveSecretUsing(null);
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_configured');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_configured'),
    ], $payload);

    expect($middleware->handle($request, fn () => new Response('OK'))->getContent())->toBe('OK');
});

it('refuses a request the resolver has no secret for with a uniform 403 message', function () {
    VerifyWebhookSignature::resolveSecretUsing(fn (): ?string => null);

    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_configured');
    $payload = '{"type":"test"}';

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_configured'),
    ], $payload);

    $middleware->handle($request, fn () => new Response('OK'));
})->throws(AccessDeniedHttpException::class, 'Invalid webhook signature.');

it('refuses a missing or blank signature header with the verification exception as the cause', function (array $headers) {
    $middleware = new VerifyWebhookSignature(webhookSecret: 'whsk_test');
    $request = Request::create('/webhook', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', ...$headers], '{"type":"test"}');

    expect(fn () => $middleware->handle($request, fn () => new Response('OK')))
        ->toThrow(function (AccessDeniedHttpException $exception) {
            expect($exception->getMessage())->toBe('Missing Payrex-Signature header.')
                ->and($exception->getPrevious())->toBeInstanceOf(WebhookVerificationException::class)
                ->and($exception->getPrevious()?->getMessage())->toBe('Missing Payrex-Signature header.');
        });
})->with([
    'missing' => [[]],
    'blank' => [['HTTP_PAYREX_SIGNATURE' => '  ']],
]);

it('verifies with rotating secrets from constructor or resolver and clears resolver', function () {
    $payload = '{"type":"test"}';
    $middleware = new VerifyWebhookSignature(webhookSecret: ['whsk_new', 'whsk_old']);

    $request = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_old'),
    ], $payload);

    expect($middleware->handle($request, fn () => new Response('OK'))->getContent())->toBe('OK');

    VerifyWebhookSignature::resolveSecretUsing(fn (): array => ['whsk_tenant_new', 'whsk_tenant_old']);
    $tenantRequest = Request::create('/webhook', 'POST', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PAYREX_SIGNATURE' => buildWebhookSignature($payload, 'whsk_tenant_old'),
    ], $payload);

    expect($middleware->handle($tenantRequest, fn () => new Response('OK'))->getContent())->toBe('OK');

    VerifyWebhookSignature::resolveSecretUsing(null);
    expect($middleware->handle($request, fn () => new Response('OK'))->getContent())->toBe('OK');
});
