<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Comparison;
use App\Support\Language;
use Illuminate\Http\Request;

final class LanguageController
{
    public function choose(Request $request)
    {
        $explicit = $request->route('locale');
        $path = Comparison::publicPath($explicit || $request->is('/') ? 'explore' : $request->path(), $request->query());
        if ($explicit) {
            return redirect("/$explicit/$path");
        }
        [$locale, $excluded] = Language::candidates((string) $request->header('Accept-Language'));
        if ($locale) {
            return redirect("/$locale/$path", 302)->header('Vary', 'Accept-Language, Cookie');
        }
        $locale = Language::fallback($request, $excluded);
        $languages = array_diff(Language::SUPPORTED, $excluded);

        return response()->view('gateway', compact('locale', 'path', 'languages'))->header('Vary', 'Accept-Language, Cookie');
    }

    public function preferences(Request $request)
    {
        $locale = $request->input('locale');
        abort_unless($locale === null || in_array($locale, Language::SUPPORTED, true), 422);
        $cookie = cookie('ww_language', $locale ?? '', $locale ? 525600 : -1, '/', null, $request->isSecure() || app()->isProduction(), true, false, 'lax');

        return response()->json(['ok' => true])->cookie($cookie);
    }
}
