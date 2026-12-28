<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Posts\PostProjection;
use App\Domain\Publications\ReleaseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class BrowserPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $directory = $request->isMethod('GET') && $request->is('api/vocabulary/*', 'api/explore/options', 'api/posts', 'api/posts/*');
        if (config('app.preview') && $request->is('api/*') && ! $directory
            && ! $request->is('api/session', 'api/preview', 'api/preferences', 'api/peers')) {
            return self::protect($request, response()->json(['code' => 'read_only_preview'], 403));
        }

        $response = $next($request);
        $generation = $request->attributes->get('ww_release');
        $slugs = $request->attributes->get('ww_post_slugs');
        if ((is_string($generation) && ! app(ReleaseService::class)->isCurrent($generation))
            || (is_array($slugs) && $slugs !== [] && ! PostProjection::stillPublic($slugs))) {
            // A correction or withdrawal may have committed while SSR was rendering.
            $response = $request->is('api/*') ? response()->json(['code' => 'refresh'], 409)
                : redirect()->to($request->fullUrl(), 303);
            if ($request->hasHeader('X-Inertia')) {
                $response = response('', 409, ['X-Inertia-Location' => $request->getRequestUri()]);
            }
        }

        return self::protect($request, $response);
    }

    public static function protect(Request $request, Response $response): Response
    {
        $vite = app()->environment('local') && is_file(public_path('hot'));
        $assets = $vite ? ' http://127.0.0.1:5173' : '';
        $ws = $vite ? ' ws://127.0.0.1:5173' : '';
        $headers = $response->headers;
        if (config('app.e2e') && config('database.connections.pgsql.database') === 'ww_e2e' && ! config('database.connections.pgsql.url')) {
            $headers->set('X-WageWatchers-Sandbox', 'ww_e2e');
        }
        $headers->set('Cache-Control', 'private, no-store');
        $headers->set('Content-Language', app()->getLocale());
        $headers->set('Referrer-Policy', 'no-referrer');
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $headers->set('Content-Security-Policy', "default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self'$assets; style-src 'self' 'unsafe-inline'$assets; connect-src 'self'$assets$ws; font-src 'self'$assets; img-src 'self' data: blob:; worker-src 'self' blob:");
        if (! $response->isSuccessful() || $request->getQueryString() || config('app.preview') ||
            $request->is('api/*', 'manage', '*/manage', '*/feedback', '*/share', '*/compare', 'posts', '*/posts', '*/posts/*', 'up')) {
            $headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
