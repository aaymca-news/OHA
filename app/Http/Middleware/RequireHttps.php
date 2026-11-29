<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Everything over HTTPS on the live site (decided 29 Nov 2026): a visit over plain HTTP is
 * sent to the same address over HTTPS, and browsers are told to use HTTPS for the next year
 * without asking (HSTS). Only where the site's own address is https:// and it runs in
 * production, never on a developer's computer. A proxy in front of the site that already
 * speaks HTTPS says so in X-Forwarded-Proto, so its visits are never sent round in a loop.
 */
class RequireHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! app()->isProduction() || ! str_starts_with((string) config('app.url'), 'https://')) {
            return $next($request);
        }

        if (! $request->secure() && $request->header('X-Forwarded-Proto') !== 'https') {
            return redirect()->to('https://'.$request->getHttpHost().$request->getRequestUri(), 301);
        }

        $response = $next($request);
        $response->headers->set('Strict-Transport-Security', 'max-age=31536000');

        return $response;
    }
}
