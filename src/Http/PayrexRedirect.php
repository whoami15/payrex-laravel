<?php

declare(strict_types=1);

namespace LegionHQ\LaravelPayrex\Http;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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
    ) {}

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
