<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Language;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SetLanguage
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->route('locale') ?? $request->header('X-Locale');
        if (! in_array($locale, Language::SUPPORTED, true)) {
            [$negotiated, $excluded] = Language::candidates((string) $request->header('Accept-Language'));
            $locale = $negotiated ?? Language::fallback($request, $excluded);
        }

        app()->setLocale($locale);

        return $next($request);
    }
}
