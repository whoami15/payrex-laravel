<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Middleware;

use Closure;
use Illuminate\Http\Request;
use LegionHQ\LaravelPayrex\Exceptions\WebhookVerificationException;
use LegionHQ\LaravelPayrex\WebhookSignature;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

final class VerifyWebhookSignature
{
    /**
     * The callback that resolves the webhook secret for a request.
     *
     * @var (Closure(Request): (string|null))|null
     */
    protected static ?Closure $secretResolver = null;

    /**
     * Create a new webhook signature verification middleware instance.
     */
    public function __construct(
        protected readonly string $webhookSecret,
        protected readonly int $tolerance = 300,
    ) {}

    /**
     * Verify the webhook signature and pass the request through.
     *
     * A missing webhook secret is a configuration error, so it is thrown as a
     * reported exception (500) instead of being answered with a silent 403.
     * A secret resolver that returns null has no secret for this request,
     * such as an unknown tenant, and that request is answered with a 403.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $signature = $request->header('Payrex-Signature', '');

        if ($signature === '') {
            $exception = WebhookVerificationException::missingHeader();

            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        $secret = self::$secretResolver !== null
            ? (self::$secretResolver)($request)
            : $this->webhookSecret;

        if ($secret === null) {
            throw new AccessDeniedHttpException('No webhook secret is available for this request.');
        }

        if ($secret === '') {
            throw WebhookVerificationException::emptySecret();
        }

        try {
            WebhookSignature::verifyHeader(
                $request->getContent(),
                $signature,
                $secret,
                $this->tolerance,
            );
        } catch (WebhookVerificationException $exception) {
            throw new AccessDeniedHttpException($exception->getMessage(), $exception);
        }

        return $next($request);
    }

    /**
     * Resolve the webhook secret per request, for example per tenant, instead of using `payrex.webhook.secret`.
     *
     * Return null from the callback when the request belongs to no one you
     * know; it is then refused with a 403. Pass null instead of a callback
     * to go back to the configured secret.
     *
     * @param  (Closure(Request): (string|null))|null  $callback
     */
    public static function resolveSecretUsing(?Closure $callback): void
    {
        self::$secretResolver = $callback;
    }
}
