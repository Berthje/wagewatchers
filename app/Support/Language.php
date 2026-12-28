<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Request;

final class Language
{
    public const SUPPORTED = ['en', 'nl', 'fr', 'de'];

    /** An explicit q=0 denies a parent language unless a more specific tag is preferred. */
    public static function candidates(string $header): array
    {
        $choices = $excluded = [];
        foreach (explode(',', strtolower(substr($header, 0, 2048))) as $part) {
            if (! preg_match('/^([a-z]{2,8})(?:-[a-z\d]{1,8})*(?:\s*;\s*q\s*=\s*(0(?:\.\d{0,3})?|1(?:\.0{0,3})?))?$/D', trim($part), $match)) {
                continue;
            }

            $code = $match[1];
            if (! in_array($code, self::SUPPORTED, true)) {
                continue;
            }
            $weight = (float) ($match[2] ?? 1);
            if ($weight === 0.0) {
                if (! str_contains($match[0], '-')) {
                    $excluded[$code] = true;
                }
            } elseif (! isset($choices[$code]) || $weight > $choices[$code][0]) {
                $choices[$code] = [$weight, str_contains($match[0], '-')];
            }
        }

        uasort($choices, static fn ($a, $b) => $b[0] <=> $a[0]);
        $language = null;
        foreach ($choices as $code => [, $specific]) {
            if ($specific || ! isset($excluded[$code])) {
                $language = $code;
                break;
            }
        }

        return [$language, array_keys($excluded)];
    }

    /** WW_COUNTRY is a trusted FastCGI parameter, never an HTTP header. */
    public static function fallback(Request $request, array $excluded = []): string
    {
        $geo = match ($request->server('WW_COUNTRY')) {
            'NL' => 'nl',
            'DE', 'AT' => 'de',
            'FR' => 'fr',
            default => null,
        };
        foreach ([$geo, $request->cookie('ww_language'), 'en', ...self::SUPPORTED] as $choice) {
            if (in_array($choice, self::SUPPORTED, true) && ! in_array($choice, $excluded, true)) {
                return $choice;
            }
        }

        return 'en';
    }
}
