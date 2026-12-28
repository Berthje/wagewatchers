<?php

declare(strict_types=1);

namespace App\Domain\Ownership;

use Closure;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** Require a CSRF token even when Fetch Metadata alone would pass Laravel's web check. */
final class PrivateRequest extends PreventRequestForgery
{
    public function handle($request, Closure $next)
    {
        $response = $this->check($request) ?? $next($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        if ($response->isSuccessful() || $response->isRedirect()) {
            foreach ($request->attributes->get('private_cookies', []) as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }

        return $response;
    }

    private function check(Request $request): ?Response
    {
        $origin = $request->headers->get('Origin');
        $site = $request->headers->get('Sec-Fetch-Site');

        if (($origin !== null && $origin !== $request->getSchemeAndHttpHost())
            || ($site !== null && ! in_array($site, ['same-origin', 'none'], true))) {
            return response()->json(['code' => 'wrong_origin'], 403);
        }

        if ($request->query->count() || $request->isPrecognitive() || $request->isAttemptingPrecognition()) {
            return response()->json(['code' => 'invalid_request'], 400);
        }

        if ($request->isMethod('HEAD')) {
            return response()->noContent();
        }

        if ($this->isReading($request)) {
            return null;
        }

        if (! $this->tokensMatch($request)) {
            return response()->json(['code' => 'session_expired'], 419);
        }

        $form = $request->is('api/restore') && $request->getContentTypeFormat() === 'form';
        if (! $request->isJson() && ! $form) {
            return response()->json(['code' => 'json_required'], 415);
        }

        if (strlen($request->getContent()) > 49152) {
            return response()->json(['code' => 'too_large'], 413);
        }

        if ($request->isJson() && (! json_validate($request->getContent(), 16)
            || ! str_starts_with(ltrim($request->getContent()), '{'))) {
            return response()->json(['code' => 'invalid_request'], 400);
        }

        $input = json_encode($request->input('input'));
        if ($input === false) {
            return response()->json(['code' => 'invalid_request'], 400);
        }
        if (preg_match('/(?:WW1|FB1)[\s-]*(?:[a-f0-9]{8}[\s-]*){12}/i', $input)) {
            return response()->json(['code' => 'private_key_in_content'], 422);
        }

        return null;
    }

    /** Cookies are encrypted by the web group and attached only after a successful operation. */
    public static function cookie(Request $request, string $name, ?string $value, int $expiry = 1): void
    {
        $cookies = $request->attributes->get('private_cookies', []);
        $cookies[$name] = new Cookie(
            $name, $value, $expiry, '/api', null,
            $request->isSecure() || config('session.secure') || app()->isProduction(),
            true, false, Cookie::SAMESITE_STRICT,
        );
        $request->attributes->set('private_cookies', $cookies);
    }

    public static function deny(int $status = 404, string $code = 'unavailable'): never
    {
        abort(response()->json(['code' => $code], $status));
    }

    public static function confirm(Request $request): void
    {
        if ($request->input('confirm') !== true) {
            self::deny(422, 'confirmation_required');
        }
    }
}
