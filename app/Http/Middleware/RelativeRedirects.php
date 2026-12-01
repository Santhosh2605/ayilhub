<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rewrites same-host redirects to a path-only Location header.
 *
 * Laravel builds absolute redirect URLs from the scheme it believes it is
 * serving. Behind a TLS-terminating proxy that does not send
 * X-Forwarded-Proto, that guess is `http`, so a browser on an https page gets
 * bounced to http and the request dies at the proxy.
 *
 * A relative Location is valid (RFC 7231 §7.1.2) and is resolved by the
 * browser against the URL it actually used, so the scheme and host always
 * stay correct — on an intranet over plain http just as much as behind TLS.
 *
 * Redirects to other hosts are left alone.
 */
class RelativeRedirects
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        return $response instanceof RedirectResponse
            ? self::relativise($response, $request)
            : $response;
    }

    /**
     * Strip scheme and host from a redirect that points back at us.
     *
     * Also called from the exception handler: responses produced by rendering
     * an exception do not travel back through the middleware stack.
     */
    public static function relativise(RedirectResponse $response, Request $request): RedirectResponse
    {
        $parts = parse_url($response->getTargetUrl());

        if (! isset($parts['host']) || $parts['host'] !== $request->getHost()) {
            return $response;
        }

        $response->setTargetUrl(
            ($parts['path'] ?? '/')
            .(isset($parts['query']) ? '?'.$parts['query'] : '')
            .(isset($parts['fragment']) ? '#'.$parts['fragment'] : '')
        );

        return $response;
    }
}
