<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecureResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction()) {
            if (! ($request->isSecure() && str_starts_with(config('app.url'), 'https://') &&
                hash_equals(rtrim(config('app.url'), '/'), $request->getSchemeAndHttpHost()) &&
                ! config('app.debug') && config('session.secure') && config('session.http_only')
                && config('session.encrypt') && in_array(config('session.same_site'), ['lax', 'strict'], true))) {
                return response('Konfigurasi HTTPS atau sesi sekolah belum aman.', 503, ['Cache-Control' => 'no-store']);
            }
        }
        $response = $next($request);
        $response->headers->set('Content-Security-Policy', "default-src 'self'; base-uri 'none'; object-src 'none'; frame-ancestors 'none'; frame-src 'none'; form-action 'self'; img-src 'self' data: blob:; font-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'");
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'same-origin');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), display-capture=()');
        $response->headers->set('Cache-Control', 'no-store, private, max-age=0');
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
