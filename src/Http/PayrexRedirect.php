<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Http;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use InvalidArgumentException;

/**
 * Sends the browser to a PayRex-hosted page, from a regular request or an Inertia visit.
 *
 * Inertia follows a plain redirect with XHR, which cannot leave the app's
 * domain, so an Inertia visit gets the 409 and X-Inertia-Location header
 * that make the Inertia client do a full page visit instead.
 */
final readonly class PayrexRedirect implements Responsable
{
    /**
     * Create a redirect to the given PayRex URL.
     */
    public function __construct(
        public string $url,
    ) {
        $host = parse_url($url, PHP_URL_HOST);

        if (
            trim($url) === ''
            || preg_match('/[\x00-\x1F\x7F\s]/', $url) === 1
            || ! preg_match('#^https?://#i', $url)
            || filter_var($url, FILTER_VALIDATE_URL) === false
            || ! is_string($host)
            || $host === ''
        ) {
            throw new InvalidArgumentException('PayRex redirect URL must be a valid http or https URL.');
        }
    }

    /**
     * Create the HTTP response for the request.
     *
     * @param  Request  $request
     */
    public function toResponse($request): RedirectResponse|Response
    {
        if ($request->headers->has('X-Inertia')) {
            return new Response('', 409, ['X-Inertia-Location' => $this->url]);
        }

        return new RedirectResponse($this->url, 303);
    }
}
