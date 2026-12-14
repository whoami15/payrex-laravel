<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Middleware;

use Closure;
use Illuminate\Http\Request;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\WebhookSignature;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class VerifyWebhookSignature
{
    /**
     * The callback that resolves the webhook secret(s) for a request.
     *
     * @var (Closure(Request): (string|array<int, string>|null))|null
     */
    protected static ?Closure $secretResolver = null;

    /**
     * Create a new webhook signature verification middleware instance.
     *
     * @param  string|array<int, string>  $webhookSecret
     */
    public function __construct(
        #[SensitiveParameter]
        protected readonly string|array $webhookSecret,
        protected readonly int $tolerance = 300,
    ) {}

    /**
     * Verify the webhook signature and pass the request through.
     *
     * A missing webhook secret is a configuration error, so MissingWebhookSecretException
     * bubbles as a reported 500 instead of being answered with a silent 403.
     * A secret resolver that returns null has no secret for this request
     * (such as an unknown tenant) and returns the same generic 403 message
     * as a bad signature so callers cannot enumerate valid tenants.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->header('Payrex-Signature');

        if (! is_string($signature) || trim($signature) === '') {
            $exception = WebhookVerificationException::missingHeader();

            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        $secret = self::$secretResolver !== null
            ? (self::$secretResolver)($request)
            : $this->webhookSecret;

        if ($secret === null) {
            throw new AccessDeniedHttpException('Invalid webhook signature.');
        }

        try {
            WebhookSignature::verifyHeader(
                $request->getContent(),
                $signature,
                $secret,
                $this->tolerance,
            );
        } catch (WebhookVerificationException $exception) {
            throw new AccessDeniedHttpException('Invalid webhook signature.', $exception);
        }

        return $next($request);
    }

    /**
     * Resolve the webhook secret(s) per request, for example per tenant, instead of using `payrex.webhook.secret`.
     *
     * Return null from the callback when the request belongs to no one you
     * know; it is then refused with a 403. Return a single secret or a list
     * of secrets during secret rotation. Pass null instead of a callback to
     * go back to the configured secret.
     *
     * @param  (Closure(Request): (string|array<int, string>|null))|null  $callback
     */
    public static function resolveSecretUsing(?Closure $callback): void
    {
        self::$secretResolver = $callback;
    }

    /**
     * Forget any custom webhook secret resolver and revert to the configured secret.
     */
    public static function clearSecretResolver(): void
    {
        self::$secretResolver = null;
    }

    /**
     * Redact the configured webhook secret(s) from debug output such as var_dump(), dd(), and exception renderers.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'webhookSecret' => WebhookSignature::normalizeSecrets($this->webhookSecret) !== [] ? '[REDACTED]' : '',
            'tolerance' => $this->tolerance,
            'hasSecretResolver' => self::$secretResolver !== null,
        ];
    }
}
